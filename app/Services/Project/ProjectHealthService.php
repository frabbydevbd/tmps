<?php

namespace App\Services\Project;

use App\Models\Project\Project;
use Carbon\CarbonImmutable;

/**
 * Project health from documented rules (config/projects.php). The result
 * lists every rule that fired with its severity, so the same inputs always
 * give the same answer and anyone can see why:
 *
 * - past_planned_end (off track): open and past its planned end.
 * - milestone_late (at risk; off track once a milestone is
 *   milestone_off_track_days late): an open milestone is past its target.
 * - deliverable_late (at risk): a deliverable is past due and not accepted.
 * - upstream_late (at risk): a project this one depends on is unfinished
 *   and past its planned end.
 * - over_budget (at risk at 100%, off track at over_budget_off_track_percent).
 * - overdue_urgent / overdue_tasks / blocked_tasks (at risk).
 * - behind_schedule (at risk): share of planned time used minus share of
 *   work done is at least schedule_variance_points.
 * - ending_soon (at risk): ends within ending_soon_days with less than
 *   ending_soon_min_percent done.
 */
final class ProjectHealthService
{
    public const ON_TRACK = 'on_track';

    public const AT_RISK = 'at_risk';

    public const OFF_TRACK = 'off_track';

    public const LEVELS = [
        self::ON_TRACK => 'On track',
        self::AT_RISK => 'At risk',
        self::OFF_TRACK => 'Off track',
    ];

    /**
     * @param  array<string, int|null>  $taskStats  ProjectService::taskStats() row (with blocked and overdue_urgent)
     * @param  array<string, mixed>  $milestoneStats  ProjectService::milestoneStats() row
     * @param  array{spent?: float|null, late_upstream?: int, late_deliverables?: int}  $facts  budget spending, late upstream projects and late deliverables
     * @return array{level: string, label: string, version: int, reasons: array<int, array{code: string, severity: string, message: string}>}|null
     */
    public function evaluate(Project $project, array $taskStats, array $milestoneStats, array $facts = [], ?CarbonImmutable $today = null): ?array
    {
        if ($project->isClosed() || $project->isArchived()) {
            return null;
        }

        $rules = config('projects.health');
        $today ??= CarbonImmutable::today();
        $reasons = [];
        $add = function (string $code, string $severity, string $message) use (&$reasons) {
            $reasons[] = ['code' => $code, 'severity' => $severity, 'message' => $message];
        };
        $plural = fn (int $count, string $word) => $count.' '.$word.($count === 1 ? '' : 's');

        $end = $project->planned_end_date ? CarbonImmutable::parse($project->planned_end_date) : null;
        $start = $project->planned_start_date ? CarbonImmutable::parse($project->planned_start_date) : null;
        $percent = $taskStats['percent'] ?? null;

        if ($end && $end->lt($today)) {
            $add('past_planned_end', self::OFF_TRACK, 'Past its planned end ('.$end->format('M j, Y').')');
        }

        $lateMilestones = (int) ($milestoneStats['overdue'] ?? 0);
        if ($lateMilestones) {
            $oldest = isset($milestoneStats['oldest_overdue_date']) ? CarbonImmutable::parse($milestoneStats['oldest_overdue_date']) : null;
            $daysLate = $oldest ? (int) $oldest->diffInDays($today) : 0;
            $severity = $daysLate >= $rules['milestone_off_track_days'] ? self::OFF_TRACK : self::AT_RISK;
            $add('milestone_late', $severity, $plural($lateMilestones, 'milestone').' past the target date'.($daysLate ? " (up to {$daysLate} days late)" : ''));
        }

        if ($lateDeliverables = (int) ($facts['late_deliverables'] ?? 0)) {
            $add('deliverable_late', self::AT_RISK, $plural($lateDeliverables, 'deliverable').' past the due date and not accepted');
        }

        // A count only: the upstream project may be one the viewer cannot see.
        if ($upstream = (int) ($facts['late_upstream'] ?? 0)) {
            $add('upstream_late', self::AT_RISK, 'Waiting on '.$plural($upstream, 'project').' that '.($upstream === 1 ? 'is' : 'are').' unfinished and past the planned end');
        }

        $budget = $project->budget_amount !== null ? (float) $project->budget_amount : null;
        $spent = isset($facts['spent']) ? (float) $facts['spent'] : null;
        if ($budget && $spent !== null && $spent >= $budget) {
            $used = (int) floor($spent * 100 / $budget);
            $severity = $used >= $rules['over_budget_off_track_percent'] ? self::OFF_TRACK : self::AT_RISK;
            // No amounts here: health is shown to people who may not see money.
            $add('over_budget', $severity, $severity === self::OFF_TRACK
                ? 'Spending is more than '.($rules['over_budget_off_track_percent'] - 100).'% over the budget'
                : 'Spending has reached the budget');
        }

        if ($urgent = (int) ($taskStats['overdue_urgent'] ?? 0)) {
            $add('overdue_urgent', self::AT_RISK, $plural($urgent, 'urgent task').' overdue');
        }
        $overdue = (int) ($taskStats['overdue'] ?? 0) - $urgent;
        if ($overdue > 0) {
            $add('overdue_tasks', self::AT_RISK, $plural($overdue, ($urgent ? 'other ' : '').'overdue task'));
        }
        if ($blocked = (int) ($taskStats['blocked'] ?? 0)) {
            $add('blocked_tasks', self::AT_RISK, $plural($blocked, 'blocked task'));
        }

        if ($start && $end && $end->gt($start) && $percent !== null && $today->gt($start) && $end->gte($today)) {
            $elapsed = (int) floor($start->diffInDays($today) * 100 / $start->diffInDays($end));
            if ($elapsed - $percent >= $rules['schedule_variance_points']) {
                $add('behind_schedule', self::AT_RISK, "{$elapsed}% of the planned time used but {$percent}% of the work done");
            }
        }

        if ($end && $end->gte($today)) {
            $daysLeft = (int) $today->diffInDays($end);
            if ($daysLeft <= $rules['ending_soon_days'] && ($percent ?? 0) < $rules['ending_soon_min_percent']) {
                $add('ending_soon', self::AT_RISK, 'Ends in '.$plural($daysLeft, 'day').' with '.($percent ?? 0).'% done');
            }
        }

        $level = collect($reasons)->contains('severity', self::OFF_TRACK) ? self::OFF_TRACK
            : ($reasons ? self::AT_RISK : self::ON_TRACK);

        return [
            'level' => $level,
            'label' => self::LEVELS[$level],
            'version' => $rules['version'],
            'reasons' => $reasons ?: [['code' => 'on_track', 'severity' => self::ON_TRACK, 'message' => 'No late milestones, overdue or blocked work, and the schedule holds']],
        ];
    }
}
