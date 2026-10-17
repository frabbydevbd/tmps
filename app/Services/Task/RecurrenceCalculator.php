<?php

namespace App\Services\Task;

use App\Models\Task\TaskRecurrence;
use Carbon\CarbonImmutable;

/**
 * Pure date arithmetic for recurrence rules, anchored on the series start
 * date. Weeks start on Monday; monthly and yearly dates that do not exist in a
 * month (31st, 29 February) fall back to the month's last day.
 */
final class RecurrenceCalculator
{
    /**
     * The first date of the rule strictly after $after, ignoring end conditions.
     */
    public function nextAfter(TaskRecurrence $rule, CarbonImmutable $after): CarbonImmutable
    {
        $start = $rule->start_date->startOfDay();
        $after = $after->startOfDay();

        if ($after->lt($start)) {
            return $this->firstOnOrAfter($rule, $start);
        }

        return match ($rule->frequency) {
            'daily' => $start->addDays((intdiv((int) $start->diffInDays($after), $rule->interval) + 1) * $rule->interval),
            'weekly' => $this->nextWeekly($rule, $start, $after->addDay()),
            'monthly' => $this->nextMonthly($rule, $start, $after),
            'yearly' => $this->nextYearly($rule, $start, $after),
        };
    }

    /**
     * Whether a date may still be generated given the end condition and how
     * many occurrences exist so far.
     */
    public function isWithinEnd(TaskRecurrence $rule, CarbonImmutable $date, int $occurrencesSoFar): bool
    {
        return match ($rule->end_type) {
            'until' => $date->lte($rule->end_date),
            'count' => $occurrencesSoFar < $rule->max_occurrences,
            default => true,
        };
    }

    /**
     * The next date that may still be generated after $after, or null when the
     * series has ended.
     */
    public function nextAllowedAfter(TaskRecurrence $rule, CarbonImmutable $after, int $occurrencesSoFar): ?CarbonImmutable
    {
        $next = $this->nextAfter($rule, $after);

        return $this->isWithinEnd($rule, $next, $occurrencesSoFar) ? $next : null;
    }

    /**
     * @return array<int, string> up to $count upcoming dates after $after
     */
    public function preview(TaskRecurrence $rule, CarbonImmutable $after, int $occurrencesSoFar, int $count = 5): array
    {
        $dates = [];
        $cursor = $after;
        while (count($dates) < $count && ($next = $this->nextAllowedAfter($rule, $cursor, $occurrencesSoFar + count($dates)))) {
            $dates[] = $next->toDateString();
            $cursor = $next;
        }

        return $dates;
    }

    private function firstOnOrAfter(TaskRecurrence $rule, CarbonImmutable $date): CarbonImmutable
    {
        return match ($rule->frequency) {
            'weekly' => $this->nextWeekly($rule, $rule->start_date->startOfDay(), $date),
            default => $rule->start_date->startOfDay(),
        };
    }

    /**
     * First matching weekday on or after $from in a week that is a multiple of
     * the interval away from the start week.
     */
    private function nextWeekly(TaskRecurrence $rule, CarbonImmutable $start, CarbonImmutable $from): CarbonImmutable
    {
        $weekdays = $rule->weekdays ?: [$start->dayOfWeekIso];
        $anchorWeek = $start->startOfWeek(CarbonImmutable::MONDAY);

        for ($offset = 0; $offset < 7 * ($rule->interval + 1); $offset++) {
            $candidate = $from->addDays($offset);
            $weeksSinceStart = intdiv((int) round($anchorWeek->diffInDays($candidate->startOfWeek(CarbonImmutable::MONDAY))), 7);

            if ($weeksSinceStart % $rule->interval === 0 && in_array($candidate->dayOfWeekIso, $weekdays, true)) {
                return $candidate;
            }
        }

        throw new \LogicException('No weekly occurrence found; weekdays must not be empty.');
    }

    private function nextMonthly(TaskRecurrence $rule, CarbonImmutable $start, CarbonImmutable $after): CarbonImmutable
    {
        $day = $rule->month_day ?? $start->day;
        $monthsBetween = ($after->year - $start->year) * 12 + ($after->month - $start->month);
        $step = max(0, intdiv($monthsBetween, $rule->interval));

        while (true) {
            $month = $start->startOfMonth()->addMonthsNoOverflow($step * $rule->interval);
            $candidate = $month->day(min($day, $month->daysInMonth));
            if ($candidate->gt($after)) {
                return $candidate;
            }
            $step++;
        }
    }

    private function nextYearly(TaskRecurrence $rule, CarbonImmutable $start, CarbonImmutable $after): CarbonImmutable
    {
        $step = max(0, intdiv($after->year - $start->year, $rule->interval));

        while (true) {
            $candidate = $start->addYearsNoOverflow($step * $rule->interval);
            if ($candidate->gt($after)) {
                return $candidate;
            }
            $step++;
        }
    }
}
