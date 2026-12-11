<?php

namespace App\Console\Commands;

use App\Support\BorrowingDecisionMail;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckBorrowingOverdue extends Command
{
    protected $signature = 'borrowing:check-overdue';

    protected $description = 'Send Due Today, Overdue (24h), and Overdue (7+ days) borrow notifications and mark past-due borrows as Overdue';

    public function handle(): int
    {
        if (! Schema::hasTable('borrowing_records_table')) {
            $this->warn('borrowing_records_table is missing.');

            return self::SUCCESS;
        }

        if (! Schema::hasColumn('borrowing_records_table', 'borrowing_expected_return_date')) {
            $this->warn('Expected return column is missing.');

            return self::SUCCESS;
        }

        $now = Carbon::now();
        $todayStart = $now->copy()->startOfDay();
        $todayEnd = $now->copy()->endOfDay();
        $sevenDaysAgo = $now->copy()->subDays(7);

        $hasDueTodayCol = Schema::hasColumn('borrowing_records_table', 'borrowing_due_today_notified_at');
        $hasOverdueCol = Schema::hasColumn('borrowing_records_table', 'borrowing_overdue_notified_at');
        $hasOverdue7dCol = Schema::hasColumn('borrowing_records_table', 'borrowing_overdue_7d_notified_at');
        $hasSlip = Schema::hasColumn('borrowing_records_table', 'borrowing_transaction_no');

        $dueTodaySent = 0;
        $marked = 0;
        $overdue24hSent = 0;
        $overdue7dSent = 0;

        // -----------------------------------------------------------------
        // 1. DUE TODAY REMINDERS
        // -----------------------------------------------------------------
        if ($hasDueTodayCol) {
            $dueTodayRows = DB::table('borrowing_records_table')
                ->where('borrowing_status', 'Borrowed')
                ->whereNotNull('borrowing_expected_return_date')
                ->whereBetween('borrowing_expected_return_date', [$todayStart, $todayEnd])
                ->whereNull('borrowing_due_today_notified_at')
                ->orderBy('borrowing_record_id')
                ->get();

            foreach ($this->groupBySlip($dueTodayRows, $hasSlip) as $group) {
                if ($group['slip'] !== '' && BorrowingDecisionMail::sendDueToday($group['slip'])) {
                    $dueTodaySent++;
                    DB::table('borrowing_records_table')
                        ->whereIn('borrowing_record_id', $group['ids'])
                        ->whereNull('borrowing_due_today_notified_at')
                        ->update(['borrowing_due_today_notified_at' => $now]);
                }
            }
        }

        // -----------------------------------------------------------------
        // 2. OVERDUE (24 HOURS / PAST DUE)
        // -----------------------------------------------------------------
        $dueRows = DB::table('borrowing_records_table')
            ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
            ->whereNotNull('borrowing_expected_return_date')
            ->where('borrowing_expected_return_date', '<', $now)
            ->when(
                $hasOverdueCol,
                fn ($q) => $q->where(function ($inner) {
                    $inner->whereNull('borrowing_overdue_notified_at')
                        ->orWhere('borrowing_status', 'Borrowed');
                })
            )
            ->orderBy('borrowing_record_id')
            ->get();

        foreach ($this->groupBySlip($dueRows, $hasSlip) as $group) {
            $needsStatus = collect($group['rows'])->contains(fn ($r) => (string) ($r->borrowing_status ?? '') === 'Borrowed');
            $needsEmail = ! $hasOverdueCol || collect($group['rows'])->contains(fn ($r) => empty($r->borrowing_overdue_notified_at));

            if ($needsStatus) {
                $marked += (int) DB::table('borrowing_records_table')
                    ->whereIn('borrowing_record_id', $group['ids'])
                    ->where('borrowing_status', 'Borrowed')
                    ->update(['borrowing_status' => 'Overdue']);
            }

            if ($needsEmail) {
                if ($group['slip'] !== '' && BorrowingDecisionMail::sendOverdue($group['slip'])) {
                    $overdue24hSent++;
                    if ($hasOverdueCol) {
                        DB::table('borrowing_records_table')
                            ->whereIn('borrowing_record_id', $group['ids'])
                            ->whereNull('borrowing_overdue_notified_at')
                            ->update(['borrowing_overdue_notified_at' => $now]);
                    }
                }
            }
        }

        // -----------------------------------------------------------------
        // 3. OVERDUE BY 7+ DAYS ESCALATION
        // -----------------------------------------------------------------
        if ($hasOverdue7dCol) {
            $overdue7dRows = DB::table('borrowing_records_table')
                ->whereIn('borrowing_status', ['Borrowed', 'Overdue'])
                ->whereNotNull('borrowing_expected_return_date')
                ->where('borrowing_expected_return_date', '<=', $sevenDaysAgo)
                ->whereNull('borrowing_overdue_7d_notified_at')
                ->orderBy('borrowing_record_id')
                ->get();

            foreach ($this->groupBySlip($overdue7dRows, $hasSlip) as $group) {
                if ($group['slip'] !== '' && BorrowingDecisionMail::sendOverdue7Days($group['slip'])) {
                    $overdue7dSent++;
                    DB::table('borrowing_records_table')
                        ->whereIn('borrowing_record_id', $group['ids'])
                        ->whereNull('borrowing_overdue_7d_notified_at')
                        ->update(['borrowing_overdue_7d_notified_at' => $now]);
                }
            }
        }

        $this->info("Due Today emails: {$dueTodaySent}; Overdue marked: {$marked}; Overdue 24h emails: {$overdue24hSent}; Overdue 7d emails: {$overdue7dSent}.");

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return array<string, array{slip: string, ids: list<int>, rows: list<object>}>
     */
    private function groupBySlip($rows, bool $hasSlip): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $slip = $hasSlip ? trim((string) ($row->borrowing_transaction_no ?? '')) : '';
            $key = $slip !== '' ? 'slip:'.$slip : 'id:'.(int) $row->borrowing_record_id;
            if (! isset($groups[$key])) {
                $groups[$key] = ['slip' => $slip, 'ids' => [], 'rows' => []];
            }
            $groups[$key]['ids'][] = (int) $row->borrowing_record_id;
            $groups[$key]['rows'][] = $row;
        }

        return $groups;
    }
}
