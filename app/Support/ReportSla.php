<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportSla
{
    /** @var array<string, array{response_hours:int,resolution_hours:int}>|null */
    private static ?array $cachedRules = null;

    /**
     * Default campus maintenance SLA targets in hours.
     *
     * @return array<string, array{response_hours:int,resolution_hours:int}>
     */
    public static function defaults(): array
    {
        return [
            ReportSeverity::CRITICAL => ['response_hours' => 1, 'resolution_hours' => 4],
            ReportSeverity::HIGH => ['response_hours' => 4, 'resolution_hours' => 24],
            ReportSeverity::MEDIUM => ['response_hours' => 24, 'resolution_hours' => 72],
            ReportSeverity::LOW => ['response_hours' => 48, 'resolution_hours' => 168],
        ];
    }

    /**
     * @return array<string, array{response_hours:int,resolution_hours:int}>
     */
    public static function rules(): array
    {
        if (self::$cachedRules !== null) {
            return self::$cachedRules;
        }

        $rules = self::defaults();

        if (Schema::hasTable('report_sla_settings_table')) {
            $rows = DB::table('report_sla_settings_table')->get(['priority', 'response_hours', 'resolution_hours']);
            foreach ($rows as $row) {
                $p = (string) ($row->priority ?? '');
                if (isset($rules[$p])) {
                    $resp = max(1, (int) ($row->response_hours ?? $rules[$p]['response_hours']));
                    $res = max($resp, (int) ($row->resolution_hours ?? $rules[$p]['resolution_hours']));
                    $rules[$p] = [
                        'response_hours' => $resp,
                        'resolution_hours' => $res,
                    ];
                }
            }
        }

        self::$cachedRules = $rules;

        return $rules;
    }

    /**
     * @param  array<string, array{response_hours:int,resolution_hours:int}>  $input
     */
    public static function saveRules(array $input): void
    {
        if (! Schema::hasTable('report_sla_settings_table')) {
            return;
        }

        $now = now();
        foreach (self::defaults() as $priority => $def) {
            $resp = max(1, min(720, (int) ($input[$priority]['response_hours'] ?? $def['response_hours'])));
            $res = max($resp, min(2160, (int) ($input[$priority]['resolution_hours'] ?? $def['resolution_hours'])));

            $exists = DB::table('report_sla_settings_table')->where('priority', $priority)->exists();
            if ($exists) {
                DB::table('report_sla_settings_table')
                    ->where('priority', $priority)
                    ->update([
                        'response_hours' => $resp,
                        'resolution_hours' => $res,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('report_sla_settings_table')->insert([
                    'priority' => $priority,
                    'response_hours' => $resp,
                    'resolution_hours' => $res,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        self::$cachedRules = null;
    }

    public static function formatHours(int $hours): string
    {
        if ($hours >= 24 && $hours % 24 === 0) {
            $days = (int) ($hours / 24);

            return $days.' '.($days === 1 ? 'day' : 'days');
        }

        return $hours.' '.($hours === 1 ? 'hr' : 'hrs');
    }

    public static function formatMinutes(int $totalMinutes): string
    {
        $mins = max(1, abs($totalMinutes));
        if ($mins < 60) {
            return $mins.'m';
        }
        $hours = intdiv($mins, 60);
        if ($hours < 24) {
            $remM = $mins % 60;

            return $hours >= 4 || $remM === 0 ? ($hours.'h') : ($hours.'h '.$remM.'m');
        }
        $days = intdiv($hours, 24);
        $remH = $hours % 24;

        return $days >= 3 || $remH === 0 ? ($days.'d') : ($days.'d '.$remH.'h');
    }

    /**
     * Evaluate SLA status for a report row (or grouped report).
     *
     * @return array{
     *     priority:string,
     *     response_hours:int,
     *     resolution_hours:int,
     *     submitted_at:?Carbon,
     *     response_due:?Carbon,
     *     resolution_due:?Carbon,
     *     target_kind:string,
     *     state:string,
     *     label:string,
     *     detail:string,
     *     badge_class:string
     * }
     */
    public static function evaluate(object $report): array
    {
        $priority = ReportSeverity::forReport($report);
        $rules = self::rules();
        $rule = $rules[$priority] ?? $rules[ReportSeverity::MEDIUM];
        $respHours = $rule['response_hours'];
        $resHours = $rule['resolution_hours'];

        $rawSubmitted = $report->report_submitted_at
            ?? $report->report_date_submitted
            ?? $report->report_created_at
            ?? $report->created_at
            ?? null;

        $submittedAt = null;
        if ($rawSubmitted) {
            try {
                $submittedAt = Carbon::parse($rawSubmitted);
            } catch (\Throwable $e) {
                $submittedAt = null;
            }
        }

        $responseDue = $submittedAt ? $submittedAt->copy()->addHours($respHours) : null;
        $resolutionDue = $submittedAt ? $submittedAt->copy()->addHours($resHours) : null;
        $status = trim((string) ($report->report_current_status ?? $report->report_status ?? 'Pending'));

        if (! $submittedAt || ! $responseDue || ! $resolutionDue) {
            return [
                'priority' => $priority,
                'response_hours' => $respHours,
                'resolution_hours' => $resHours,
                'submitted_at' => null,
                'response_due' => null,
                'resolution_due' => null,
                'target_kind' => 'resolution',
                'state' => 'unknown',
                'label' => 'No SLA date',
                'detail' => 'Submission timestamp unavailable.',
                'badge_class' => 'bg-slate-100 text-slate-500',
            ];
        }

        if (in_array($status, ['Rejected', 'Closed / Cancelled'], true)) {
            return [
                'priority' => $priority,
                'response_hours' => $respHours,
                'resolution_hours' => $resHours,
                'submitted_at' => $submittedAt,
                'response_due' => $responseDue,
                'resolution_due' => $resolutionDue,
                'target_kind' => 'closed',
                'state' => 'closed',
                'label' => 'Closed',
                'detail' => 'Report is closed ('.$status.').',
                'badge_class' => 'bg-slate-100 text-slate-500',
            ];
        }

        if (in_array($status, ['For Replacement', 'Replaced'], true)) {
            return [
                'priority' => $priority,
                'response_hours' => $respHours,
                'resolution_hours' => $resHours,
                'submitted_at' => $submittedAt,
                'response_due' => $responseDue,
                'resolution_due' => $resolutionDue,
                'target_kind' => 'paused',
                'state' => 'paused',
                'label' => 'SLA Paused',
                'detail' => 'Paused while waiting on procurement replacement.',
                'badge_class' => 'bg-slate-100 text-slate-600',
            ];
        }

        if ($status === 'Resolved') {
            $rawResolved = $report->report_resolved_at
                ?? $report->report_date_resolved
                ?? $report->report_updated_at
                ?? $report->updated_at
                ?? null;
            $resolvedAt = null;
            if ($rawResolved) {
                try {
                    $resolvedAt = Carbon::parse($rawResolved);
                } catch (\Throwable $e) {
                    $resolvedAt = null;
                }
            }
            $met = ! $resolvedAt || $resolvedAt->lte($resolutionDue);

            return [
                'priority' => $priority,
                'response_hours' => $respHours,
                'resolution_hours' => $resHours,
                'submitted_at' => $submittedAt,
                'response_due' => $responseDue,
                'resolution_due' => $resolutionDue,
                'target_kind' => 'resolution',
                'state' => $met ? 'met' : 'missed',
                'label' => $met ? 'Met SLA' : 'Missed SLA',
                'detail' => $met
                    ? 'Resolved within '.self::formatHours($resHours).' target.'
                    : 'Resolved '.self::formatMinutes((int) $resolutionDue->diffInMinutes($resolvedAt)).' past target.',
                'badge_class' => $met ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700',
            ];
        }

        $now = now();
        $isPending = $status === 'Pending';
        $targetKind = $isPending ? 'response' : 'resolution';
        $due = $isPending ? $responseDue : $resolutionDue;
        $windowMinutes = ($isPending ? $respHours : $resHours) * 60;

        if ($now->gt($due)) {
            $overMins = (int) $due->diffInMinutes($now);

            return [
                'priority' => $priority,
                'response_hours' => $respHours,
                'resolution_hours' => $resHours,
                'submitted_at' => $submittedAt,
                'response_due' => $responseDue,
                'resolution_due' => $resolutionDue,
                'target_kind' => $targetKind,
                'state' => 'breached',
                'label' => 'Overdue by '.self::formatMinutes($overMins),
                'detail' => ($isPending ? 'Response' : 'Resolution').' SLA breached (due '.$due->format('M j, g:i A').').',
                'badge_class' => 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/70',
            ];
        }

        $remMins = (int) $now->diffInMinutes($due);
        $isAtRisk = $windowMinutes > 0 && ($remMins / $windowMinutes) <= 0.25;

        return [
            'priority' => $priority,
            'response_hours' => $respHours,
            'resolution_hours' => $resHours,
            'submitted_at' => $submittedAt,
            'response_due' => $responseDue,
            'resolution_due' => $resolutionDue,
            'target_kind' => $targetKind,
            'state' => $isAtRisk ? 'at_risk' : 'on_track',
            'label' => 'Due in '.self::formatMinutes($remMins),
            'detail' => ($isPending ? 'Response' : 'Resolution').' due '.$due->format('M j, g:i A').'.',
            'badge_class' => $isAtRisk
                ? 'bg-amber-50 text-amber-800 ring-1 ring-amber-200/70'
                : 'bg-slate-100 text-slate-600',
        ];
    }
}
