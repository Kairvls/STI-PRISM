<?php

namespace App\Support;

/**
 * Canonical equipment inventory status values (equipment_inventory_status).
 */
class EquipmentInventoryStatuses
{
    public const ACTIVE = 'Active';

    /** User-facing label for Active equipment (both in storage and deployed). */
    public const AVAILABLE_LABEL = 'Available';

    /** @deprecated Use AVAILABLE_LABEL; kept for backward compatibility. */
    public const IN_STOCK_LABEL = 'Available';

    public const BORROWED = 'Borrowed';

    public const UNDER_MAINTENANCE = 'Under Maintenance';

    public const MISSING = 'Missing';

    public const FOR_REPLACEMENT = 'For Replacement';

    /** Swapped out by a newer unit; awaiting repair decision or disposal. */
    public const REPLACED = 'Replaced';

    /** Sent to Equipment Disposal; still restorable until finalized. */
    public const PENDING_DISPOSAL = 'Pending Disposal';

    public const DISPOSED = 'Disposed';

    /** @var list<string> */
    public const ALL = [
        self::ACTIVE,
        self::BORROWED,
        self::UNDER_MAINTENANCE,
        self::MISSING,
        self::FOR_REPLACEMENT,
        self::REPLACED,
        self::PENDING_DISPOSAL,
        self::DISPOSED,
    ];

    /**
     * Statuses that can be chosen when adding or editing equipment.
     * Loans, replacement, and disposal are set by their own records.
     *
     * @var list<string>
     */
    public const ASSIGNABLE = [
        self::ACTIVE,
        self::UNDER_MAINTENANCE,
    ];

    /** @var list<string> */
    public const MANUAL = [
        self::ACTIVE,
        self::UNDER_MAINTENANCE,
    ];

    public static function ruleIn(): string
    {
        return 'in:'.implode(',', self::ALL);
    }

    public static function assignableRule(): string
    {
        return 'in:'.implode(',', self::ASSIGNABLE);
    }

    /**
     * User-facing label for an equipment inventory status.
     * Stored 'Active' is displayed as 'Available' across the system.
     */
    public static function display(?string $status, bool $inInventory = false): string
    {
        $status = (string) $status;

        if ($status === self::ACTIVE || $status === 'In Stock') {
            return self::AVAILABLE_LABEL;
        }

        return $status;
    }
}
