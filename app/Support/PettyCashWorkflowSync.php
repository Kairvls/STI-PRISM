<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps petty_cash_requests_table synchronized with linked Receiving Reports
 * and Accounting Liquidation Reports (mirroring the Cash Advance workflow).
 */
class PettyCashWorkflowSync
{
    public static function rrSupportsPettyCash(): bool
    {
        return Schema::hasTable('receiving_reports_table')
            && Schema::hasTable('petty_cash_requests_table')
            && Schema::hasColumn('receiving_reports_table', 'receiving_report_petty_cash_id');
    }

    public static function pcHasRrColumn(): bool
    {
        return Schema::hasTable('petty_cash_requests_table')
            && Schema::hasColumn('petty_cash_requests_table', 'petty_cash_receiving_report_id');
    }

    public static function pcHasLiqColumn(): bool
    {
        return Schema::hasTable('petty_cash_requests_table')
            && Schema::hasColumn('petty_cash_requests_table', 'petty_cash_liquidation_report_id');
    }

    public static function labelForType(?string $type): string
    {
        return $type === 'reimbursement'
            ? 'Petty Cash (Reimbursement)'
            : 'Petty Cash (Advance)';
    }

    /**
     * Link a Receiving Report to its Petty Cash request.
     */
    public static function syncFromRr(int $rrId, ?int $pettyCashId = null): void
    {
        if (! self::rrSupportsPettyCash()) {
            return;
        }

        $pcId = $pettyCashId;
        if (! $pcId) {
            $pcId = (int) DB::table('receiving_reports_table')
                ->where('receiving_report_id', $rrId)
                ->value('receiving_report_petty_cash_id');
        }

        if ($pcId <= 0 || ! self::pcHasRrColumn()) {
            return;
        }

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $pcId)
            ->update([
                'petty_cash_receiving_report_id' => $rrId,
                'updated_at' => now(),
            ]);
    }

    /**
     * Resolve the petty_cash_id for a Liquidation Report via its linked RR.
     */
    public static function pettyCashIdForLiquidation(object $liq): ?int
    {
        if (! self::rrSupportsPettyCash()) {
            return null;
        }

        $rrId = (int) ($liq->liquidation_report_receiving_report_id ?? 0);
        if ($rrId <= 0) {
            return null;
        }

        $pcId = (int) DB::table('receiving_reports_table')
            ->where('receiving_report_id', $rrId)
            ->value('receiving_report_petty_cash_id');

        return $pcId > 0 ? $pcId : null;
    }

    /**
     * Sync Petty Cash status when a linked Accounting Liquidation Report is
     * submitted, returned for revision, or approved.
     *
     * @param  string  $event  'draft' | 'submitted' | 'revision' | 'approved' | 'rejected'
     */
    public static function syncFromLiquidation(object $liq, string $event, ?string $notes = null, ?string $verifierName = null, ?int $verifierId = null): void
    {
        $pcId = self::pettyCashIdForLiquidation($liq);
        if (! $pcId) {
            return;
        }

        $pc = DB::table('petty_cash_requests_table')->where('petty_cash_id', $pcId)->first();
        if (! $pc) {
            return;
        }

        $liqId = (int) ($liq->liquidation_report_id ?? 0);
        $now = now();
        $update = [
            'updated_at' => $now,
        ];

        if ($liqId > 0 && self::pcHasLiqColumn()) {
            $update['petty_cash_liquidation_report_id'] = $liqId;
        }

        if (isset($liq->liquidation_report_summary_actual_expense) && $liq->liquidation_report_summary_actual_expense !== null) {
            $update['petty_cash_actual_spent'] = round((float) $liq->liquidation_report_summary_actual_expense, 2);
        }
        if (isset($liq->liquidation_report_summary_balance) && $liq->liquidation_report_summary_balance !== null) {
            $update['petty_cash_change_amount'] = round(max(0, (float) $liq->liquidation_report_summary_balance), 2);
        }
        if (! empty($liq->liquidation_report_cash_returned_or_no)) {
            $update['petty_cash_change_or_number'] = (string) $liq->liquidation_report_cash_returned_or_no;
        }

        if ($event === 'submitted') {
            $update['petty_cash_status'] = 'Liquidation Submitted';
            $update['petty_cash_liquidated_at'] = $now;
        } elseif ($event === 'revision' || $event === 'rejected') {
            $update['petty_cash_status'] = 'Liquidation Revision';
            if ($notes !== null && trim($notes) !== '') {
                $update['petty_cash_liquidation_revision_notes'] = trim($notes);
            }
        } elseif ($event === 'approved') {
            $update['petty_cash_status'] = 'Completed';
            $update['petty_cash_verified_at'] = $now;
            if ($verifierId) {
                $update['petty_cash_verified_by'] = $verifierId;
            }
            $update['petty_cash_verified_by_name'] = $verifierName ?: 'Accounting';
            if ($notes !== null && trim($notes) !== '') {
                $update['petty_cash_liquidation_revision_notes'] = trim($notes);
            }
        }

        DB::table('petty_cash_requests_table')
            ->where('petty_cash_id', $pcId)
            ->update($update);

        if ($event === 'approved') {
            WorkflowNotifier::toRole(
                WorkflowNotifier::ROLE_PETTY_CASH_OFFICER,
                'Petty Cash Liquidation Completed',
                ($pc->petty_cash_form_number ?: ('PCV #' . $pcId)) . ' liquidation was approved by Accounting and is now closed.',
                'petty_cash_completed',
                'petty_cash',
                $pcId,
                '/petty-cash?tab=completed&view_pc=' . $pcId,
                'Procurement'
            );
        }
    }
}
