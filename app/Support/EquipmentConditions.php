<?php

namespace App\Support;

/**
 * Canonical equipment condition values (equipment_condition_status).
 *
 * Stored DB value 'Good' is preserved for 100% backward compatibility across
 * borrowing, mobile APIs, and reporting, while displayed as 'Operational' in the UI.
 */
class EquipmentConditions
{
    public const GOOD = 'Good';

    public const UNDER_MAINTENANCE = 'Under Maintenance';

    public const CRITICAL = 'Critical';

    public const DEFECTIVE = 'Defective';

    public const DAMAGED = 'Damaged';

    public const CONDEMNED = 'Condemned';

    public const MISSING = 'Missing';

    public const DISPOSED = 'Disposed';

    /** @var list<string> */
    public const ALL = [
        self::GOOD,
        self::UNDER_MAINTENANCE,
        self::CRITICAL,
        self::DEFECTIVE,
        self::DAMAGED,
        self::CONDEMNED,
        self::MISSING,
        self::DISPOSED,
    ];

    /**
     * Conditions shown in Equipment filter dropdowns (hides legacy Defective overlap).
     *
     * @var list<string>
     */
    public const FILTERABLE = [
        self::GOOD,
        self::UNDER_MAINTENANCE,
        self::CRITICAL,
        self::DAMAGED,
        self::CONDEMNED,
        self::MISSING,
        self::DISPOSED,
    ];

    /**
     * Conditions that can be chosen when adding or editing equipment.
     * Disposed and Missing are set by Disposal / Borrowing workflows.
     *
     * @var list<string>
     */
    public const ASSIGNABLE = [
        self::GOOD,
        self::UNDER_MAINTENANCE,
        self::CRITICAL,
        self::DAMAGED,
        self::CONDEMNED,
    ];

    /**
     * Conditions that may be sent to Equipment Disposal.
     *
     * @var list<string>
     */
    public const DISPOSABLE = [
        self::CRITICAL,
        self::DEFECTIVE,
        self::DAMAGED,
        self::CONDEMNED,
    ];

    /**
     * Conditions that cannot be borrowed. Under Maintenance is also an inventory status.
     *
     * @var list<string>
     */
    public const NOT_BORROWABLE = [
        self::UNDER_MAINTENANCE,
        self::CRITICAL,
        self::DEFECTIVE,
        self::DAMAGED,
        self::CONDEMNED,
        self::MISSING,
        self::DISPOSED,
    ];

    /** User-facing label ('Good' -> 'Operational'). */
    public static function label(?string $condition): string
    {
        $val = trim((string) $condition);
        if ($val === '' || $val === self::GOOD) {
            return 'Operational';
        }

        return $val;
    }

    /** Canonical Tailwind pill classes for equipment condition badges. */
    public static function pillClasses(?string $condition): string
    {
        return match (trim((string) $condition)) {
            self::GOOD, '' => 'bg-emerald-50 text-emerald-700',
            self::UNDER_MAINTENANCE => 'bg-amber-50 text-amber-700',
            self::CRITICAL => 'bg-orange-100 text-orange-800',
            self::DAMAGED, self::DEFECTIVE => 'bg-rose-50 text-rose-700',
            self::CONDEMNED => 'bg-red-100 text-red-800',
            self::MISSING => 'bg-amber-100 text-amber-800',
            self::DISPOSED => 'bg-slate-200 text-slate-700',
            default => 'bg-slate-100 text-slate-600',
        };
    }

    /** Canonical Tailwind dot classes for equipment condition badges. */
    public static function dotClasses(?string $condition): string
    {
        return match (trim((string) $condition)) {
            self::GOOD, '' => 'bg-emerald-500',
            self::UNDER_MAINTENANCE => 'bg-amber-500',
            self::CRITICAL => 'bg-orange-600',
            self::DAMAGED, self::DEFECTIVE => 'bg-rose-500',
            self::CONDEMNED => 'bg-red-700',
            self::MISSING => 'bg-amber-600',
            self::DISPOSED => 'bg-slate-500',
            default => 'bg-slate-400',
        };
    }

    public static function ruleIn(): string
    {
        return 'in:'.implode(',', self::ALL);
    }

    public static function assignableRule(): string
    {
        return 'in:'.implode(',', array_merge(self::ASSIGNABLE, [self::DEFECTIVE]));
    }

    public static function isDisposable(?string $condition): bool
    {
        return in_array((string) $condition, self::DISPOSABLE, true);
    }

    public static function blocksBorrowing(?string $condition): bool
    {
        return in_array((string) $condition, self::NOT_BORROWABLE, true);
    }

    /**
     * Inventory status implied when saving a condition (unless set explicitly).
     */
    public static function syncInventoryStatus(string $condition): string
    {
        return match ($condition) {
            self::DISPOSED => EquipmentInventoryStatuses::DISPOSED,
            self::UNDER_MAINTENANCE => EquipmentInventoryStatuses::UNDER_MAINTENANCE,
            self::CRITICAL, self::DEFECTIVE => EquipmentInventoryStatuses::FOR_REPLACEMENT,
            self::CONDEMNED => EquipmentInventoryStatuses::PENDING_DISPOSAL,
            self::MISSING => EquipmentInventoryStatuses::MISSING,
            default => EquipmentInventoryStatuses::ACTIVE,
        };
    }
}
