<?php

namespace App\Support;

/**
 * Canonical equipment report (ticket) status values.
 *
 * Dropdown order follows chronological workflow:
 * Pending → Processing → For Replacement → Resolved → Rejected → Closed / Cancelled
 */
class ReportStatuses
{
    public const PENDING = 'Pending';

    public const PROCESSING = 'Processing';

    public const WAITING_FOR_PARTS = 'Waiting for Parts';

    public const FOR_REPLACEMENT = 'For Replacement';

    public const RESOLVED = 'Resolved';

    public const REJECTED = 'Rejected';

    public const CLOSED_CANCELLED = 'Closed / Cancelled';

    /** @var list<string> */
    public const ALL = [
        self::PENDING,
        self::PROCESSING,
        self::WAITING_FOR_PARTS,
        self::FOR_REPLACEMENT,
        self::RESOLVED,
        self::REJECTED,
        self::CLOSED_CANCELLED,
    ];

    /** User-facing display label (maps internal "Processing" to "In Progress"). */
    public static function label(?string $status): string
    {
        $val = trim((string) $status);

        return $val === self::PROCESSING ? 'In Progress' : $val;
    }

    /** Canonical Tailwind pill classes for report statuses. */
    public static function pillClasses(?string $status): string
    {
        return match (trim((string) $status)) {
            self::PENDING => 'border-amber-200 bg-amber-50 text-amber-700',
            self::PROCESSING => 'border-blue-200 bg-blue-50 text-blue-700',
            self::WAITING_FOR_PARTS => 'border-orange-200 bg-orange-50 text-orange-700',
            self::FOR_REPLACEMENT => 'border-violet-200 bg-violet-50 text-violet-700',
            self::RESOLVED => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            self::REJECTED => 'border-rose-200 bg-rose-50 text-rose-700',
            self::CLOSED_CANCELLED => 'border-slate-200 bg-slate-100 text-slate-700',
            default => 'border-slate-200 bg-slate-50 text-slate-700',
        };
    }

    /** Canonical Tailwind dot classes for report statuses. */
    public static function dotClasses(?string $status): string
    {
        return match (trim((string) $status)) {
            self::PENDING => 'bg-amber-500',
            self::PROCESSING => 'bg-blue-500',
            self::WAITING_FOR_PARTS => 'bg-orange-500',
            self::FOR_REPLACEMENT => 'bg-violet-500',
            self::RESOLVED => 'bg-emerald-500',
            self::REJECTED => 'bg-rose-500',
            self::CLOSED_CANCELLED => 'bg-slate-500',
            default => 'bg-slate-400',
        };
    }

    /** Statuses still being worked (not terminal). */
    public static function open(): array
    {
        return [
            self::PENDING,
            self::PROCESSING,
            self::WAITING_FOR_PARTS,
            self::FOR_REPLACEMENT,
        ];
    }

    /** Terminal / housekeeping statuses (clear overdue flags). */
    public static function closed(): array
    {
        return [
            self::RESOLVED,
            self::REJECTED,
            self::CLOSED_CANCELLED,
            self::FOR_REPLACEMENT,
        ];
    }

    /**
     * Allowed maintenance status transitions.
     *
     * @return array<string, list<string>>
     */
    public static function transitions(): array
    {
        return [
            self::PENDING => [
                self::PROCESSING,
                self::REJECTED,
                self::CLOSED_CANCELLED,
            ],
            self::PROCESSING => [
                self::WAITING_FOR_PARTS,
                self::FOR_REPLACEMENT,
                self::RESOLVED,
            ],
            self::WAITING_FOR_PARTS => [
                self::PROCESSING,
                self::FOR_REPLACEMENT,
                self::RESOLVED,
                self::CLOSED_CANCELLED,
            ],
            self::FOR_REPLACEMENT => [
                self::RESOLVED,
                self::CLOSED_CANCELLED,
            ],
        ];
    }

    /** Statuses maintenance can set via update form (excludes Pending as a target). */
    public static function updatableTargets(): array
    {
        return [
            self::PROCESSING,
            self::WAITING_FOR_PARTS,
            self::FOR_REPLACEMENT,
            self::RESOLVED,
            self::REJECTED,
            self::CLOSED_CANCELLED,
        ];
    }

    public static function ruleIn(): string
    {
        return 'in:'.implode(',', self::ALL);
    }

    public static function updateRuleIn(): string
    {
        return 'in:'.implode(',', self::updatableTargets());
    }
}
