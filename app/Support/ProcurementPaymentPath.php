<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment path / RFC funding type after ATP approval.
 *
 * Backed by `payment_methods_table` (File Maintenance → Payment Methods) with
 * safe fallback to the 3 core built-in methods (Direct Payment, Cash Installment,
 * Cash Advance). Each method carries its own workflow policies:
 *  - requires_liquidation: false = ends at RR, true = continues to Liquidation Report
 *  - allows_multi_supplier: false = back orders stick to original supplier, true = allow refund & new supplier
 *  - payee_is_purchaser: false = payee defaults to Supplier, true = payee defaults to Purchaser
 */
class ProcurementPaymentPath
{
    public const DIRECT_PAYMENT = 'direct_payment';

    public const CASH_INSTALLMENT = 'cash_installment';

    public const CASH_ADVANCE = 'cash_advance';

    /** @deprecated Use DIRECT_PAYMENT. Kept so existing rows still resolve. */
    public const REQUEST_FOR_CHECK = 'request_for_check';

    public const BADGE_COLORS = [
        'blue' => [
            'label' => 'Blue',
            'bg' => '#eff6ff',
            'fg' => '#1d4ed8',
            'border' => '#bfdbfe',
            'dot' => '#2563eb',
        ],
        'amber' => [
            'label' => 'Amber',
            'bg' => '#fffbeb',
            'fg' => '#b45309',
            'border' => '#fde68a',
            'dot' => '#d97706',
        ],
        'purple' => [
            'label' => 'Purple',
            'bg' => '#f3e8ff',
            'fg' => '#7e22ce',
            'border' => '#d8b4fe',
            'dot' => '#9333ea',
        ],
        'emerald' => [
            'label' => 'Emerald',
            'bg' => '#ecfdf5',
            'fg' => '#047857',
            'border' => '#a7f3d0',
            'dot' => '#059669',
        ],
        'rose' => [
            'label' => 'Rose',
            'bg' => '#fff1f2',
            'fg' => '#be123c',
            'border' => '#fecdd3',
            'dot' => '#e11d48',
        ],
        'slate' => [
            'label' => 'Slate',
            'bg' => '#f1f5f9',
            'fg' => '#475569',
            'border' => '#cbd5e1',
            'dot' => '#64748b',
        ],
    ];

    /** @var array<string, object>|null */
    private static ?array $records = null;

    public static function flushCache(): void
    {
        self::$records = null;
    }

    /**
     * @return array<string, object> keyed by payment_method_code
     */
    public static function records(bool $onlyActive = false): array
    {
        if (self::$records === null) {
            $loaded = [];
            try {
                if (Schema::hasTable('payment_methods_table')) {
                    $rows = DB::table('payment_methods_table')
                        ->orderBy('payment_method_sort_order')
                        ->orderBy('payment_method_id')
                        ->get();
                    foreach ($rows as $row) {
                        $code = trim((string) ($row->payment_method_code ?? ''));
                        if ($code !== '') {
                            $loaded[$code] = $row;
                        }
                    }
                }
            } catch (\Throwable $e) {
                $loaded = [];
            }

            if ($loaded === []) {
                $loaded = self::fallbackRecords();
            }

            self::$records = $loaded;
        }

        if (! $onlyActive) {
            return self::$records;
        }

        return array_filter(self::$records, fn ($rec) => ! empty($rec->payment_method_is_active));
    }

    public static function find(?string $path): ?object
    {
        $normalized = self::normalize($path);
        if ($normalized === null) {
            return null;
        }

        return self::records(false)[$normalized] ?? null;
    }

    /**
     * @return array<string, string> code => label
     */
    public static function labels(bool $onlyActive = false): array
    {
        $out = [];
        foreach (self::records($onlyActive) as $code => $rec) {
            $out[$code] = (string) ($rec->payment_method_name ?? ucwords(str_replace('_', ' ', $code)));
        }

        return $out;
    }

    /**
     * Active payment method codes accepted on new writes (no legacy alias).
     *
     * @return list<string>
     */
    public static function choices(): array
    {
        return array_values(array_keys(self::records(true)));
    }

    /**
     * All payment method codes accepted when reading / validating stored rows (includes inactive + legacy).
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $codes = array_keys(self::records(false));
        if (! in_array(self::REQUEST_FOR_CHECK, $codes, true)) {
            $codes[] = self::REQUEST_FOR_CHECK;
        }

        return array_values($codes);
    }

    public static function normalize(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $trimmed = trim($path);
        if ($trimmed === self::REQUEST_FOR_CHECK) {
            return self::DIRECT_PAYMENT;
        }

        $records = self::records(false);
        if (isset($records[$trimmed])) {
            return $trimmed;
        }

        // Also match by label (e.g., when a Blade partial passes "Direct Payment" or a custom name)
        $lower = strtolower($trimmed);
        foreach ($records as $code => $rec) {
            if (strtolower((string) ($rec->payment_method_name ?? '')) === $lower) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Payment method label for an RFC.
     * Falls back to the linked ATP when the check has no funding type yet.
     */
    public static function labelFromRfc(?object $rfc, ?object $atp = null): ?string
    {
        $path = $rfc->request_check_funding_type ?? null;
        if (! $path) {
            $path = $atp->authority_purchase_payment_path ?? null;
        }

        $normalized = self::normalize(is_string($path) ? $path : null);

        return $normalized ? self::label($normalized) : null;
    }

    public static function label(?string $path): string
    {
        if (! $path) {
            return 'Not chosen';
        }

        $normalized = self::normalize($path);
        if ($normalized !== null) {
            $rec = self::records(false)[$normalized] ?? null;
            if ($rec && ! empty($rec->payment_method_name)) {
                return (string) $rec->payment_method_name;
            }
        }

        return ucwords(str_replace('_', ' ', $path));
    }

    public static function shortLabel(?string $path): string
    {
        $rec = self::find($path);
        if ($rec) {
            $short = trim((string) ($rec->payment_method_short_label ?? ''));
            if ($short !== '') {
                return $short;
            }

            return (string) ($rec->payment_method_name ?? self::label($path));
        }

        return self::label($path);
    }

    public static function icon(?string $path): string
    {
        $rec = self::find($path);

        return (string) ($rec->payment_method_icon ?? 'credit-card');
    }

    /**
     * @return array{label: string, bg: string, fg: string, border: string, dot: string, inline: string}
     */
    public static function badgeStyle(?string $path): array
    {
        $rec = self::find($path);
        $colorKey = (string) ($rec->payment_method_badge_color ?? 'slate');
        $palette = self::BADGE_COLORS[$colorKey] ?? self::BADGE_COLORS['slate'];
        $palette['inline'] = "background:{$palette['bg']};color:{$palette['fg']};border:1px solid {$palette['border']};";

        return $palette;
    }

    public static function isValid(?string $path): bool
    {
        return self::normalize($path) !== null;
    }

    /** True when this payment method stops at Receiving Report (no Liquidation Report required). */
    public static function endsAtReceivingReport(?string $path): bool
    {
        $rec = self::find($path);
        if (! $rec) {
            return false;
        }

        return empty($rec->payment_method_requires_liquidation);
    }

    /** True when this payment method continues to Liquidation Report after RR. */
    public static function requiresLiquidation(?string $path): bool
    {
        $rec = self::find($path);
        if (! $rec) {
            return false;
        }

        return ! empty($rec->payment_method_requires_liquidation);
    }

    public static function endsAtLiquidation(?string $path): bool
    {
        return self::requiresLiquidation($path);
    }

    /** True when Back Orders under this payment method allow refund & replacement from another supplier. */
    public static function allowsMultiSupplier(?string $path): bool
    {
        $rec = self::find($path);
        if (! $rec) {
            return false;
        }

        return ! empty($rec->payment_method_allows_multi_supplier);
    }

    /** True when RFC Payee defaults to the Purchaser/Employee instead of the Supplier. */
    public static function payeeIsPurchaser(?string $path): bool
    {
        $rec = self::find($path);
        if (! $rec) {
            return false;
        }

        return ! empty($rec->payment_method_payee_is_purchaser);
    }

    /**
     * All payment method codes that require Liquidation Report.
     *
     * @return list<string>
     */
    public static function liquidationCodes(): array
    {
        $codes = [];
        foreach (self::records(false) as $code => $rec) {
            if (! empty($rec->payment_method_requires_liquidation)) {
                $codes[] = $code;
            }
        }

        return $codes !== [] ? $codes : [self::CASH_ADVANCE];
    }

    /**
     * All payment method codes that end at Receiving Report (no Liquidation).
     *
     * @return list<string>
     */
    public static function nonLiquidationCodes(): array
    {
        $codes = [self::REQUEST_FOR_CHECK];
        foreach (self::records(false) as $code => $rec) {
            if (empty($rec->payment_method_requires_liquidation)) {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    public static function fundingTypeForPath(?string $path): ?string
    {
        $normalized = self::normalize($path);

        return $normalized ?: null;
    }

    /**
     * SQL-friendly list of stored values that belong to a fund filter tab.
     *
     * @return list<string>
     */
    public static function storedValuesForFilter(?string $filter): array
    {
        $normalized = self::normalize($filter);
        if ($normalized === null) {
            return [];
        }

        if ($normalized === self::DIRECT_PAYMENT) {
            return [self::DIRECT_PAYMENT, self::REQUEST_FOR_CHECK];
        }

        return [$normalized];
    }

    /**
     * @return array<string, object>
     */
    private static function fallbackRecords(): array
    {
        return [
            self::DIRECT_PAYMENT => (object) [
                'payment_method_id' => 1,
                'payment_method_code' => self::DIRECT_PAYMENT,
                'payment_method_name' => 'Direct Payment',
                'payment_method_short_label' => 'Direct',
                'payment_method_description' => 'Check issued directly to the supplier. Ends at Receiving Report.',
                'payment_method_requires_liquidation' => 0,
                'payment_method_allows_multi_supplier' => 0,
                'payment_method_payee_is_purchaser' => 0,
                'payment_method_badge_color' => 'blue',
                'payment_method_icon' => 'badge-check',
                'payment_method_is_core' => 1,
                'payment_method_is_active' => 1,
                'payment_method_sort_order' => 10,
            ],
            self::CASH_INSTALLMENT => (object) [
                'payment_method_id' => 2,
                'payment_method_code' => self::CASH_INSTALLMENT,
                'payment_method_name' => 'Cash Installment',
                'payment_method_short_label' => 'Installment',
                'payment_method_description' => 'Staggered check payments to the supplier. Ends at Receiving Report.',
                'payment_method_requires_liquidation' => 0,
                'payment_method_allows_multi_supplier' => 0,
                'payment_method_payee_is_purchaser' => 0,
                'payment_method_badge_color' => 'amber',
                'payment_method_icon' => 'calendar-clock',
                'payment_method_is_core' => 1,
                'payment_method_is_active' => 1,
                'payment_method_sort_order' => 20,
            ],
            self::CASH_ADVANCE => (object) [
                'payment_method_id' => 3,
                'payment_method_code' => self::CASH_ADVANCE,
                'payment_method_name' => 'Cash Advance',
                'payment_method_short_label' => 'Cash Advance',
                'payment_method_description' => 'Funds released to the Purchaser. Ends at Liquidation Report.',
                'payment_method_requires_liquidation' => 1,
                'payment_method_allows_multi_supplier' => 1,
                'payment_method_payee_is_purchaser' => 1,
                'payment_method_badge_color' => 'purple',
                'payment_method_icon' => 'banknote',
                'payment_method_is_core' => 1,
                'payment_method_is_active' => 1,
                'payment_method_sort_order' => 30,
            ],
        ];
    }
}
