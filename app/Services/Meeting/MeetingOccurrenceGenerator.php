<?php

namespace App\Services\Meeting;

use App\Models\Meeting\MeetingSeries;
use Carbon\CarbonImmutable;

/**
 * Dates and times of a series' occurrences. Dates are local to the series
 * timezone; each occurrence starts at the series' local start time on its
 * date, so a daylight-saving change never moves a 09:00 meeting.
 */
final class MeetingOccurrenceGenerator
{
    /**
     * Local dates of the series from its start up to $until, honouring the end
     * condition.
     *
     * @param  array{frequency: string, interval: int, weekdays: array<int, int>|null, start_date: string, end_type: string, end_date: ?string, max_occurrences: ?int}  $rule
     * @return array<int, string>
     */
    public function dates(array $rule, CarbonImmutable $until): array
    {
        $start = CarbonImmutable::parse($rule['start_date'])->startOfDay();
        $limit = $rule['end_type'] === 'until' && $rule['end_date']
            ? CarbonImmutable::parse($rule['end_date'])->startOfDay()->min($until)
            : $until->startOfDay();
        // Open-ended and dated series are bounded by $limit; counted ones by their count.
        $max = $rule['end_type'] === 'count' ? min((int) $rule['max_occurrences'], MeetingSeries::MAX_OCCURRENCES) : PHP_INT_MAX;
        $interval = max(1, (int) $rule['interval']);

        $dates = [];
        $add = function (CarbonImmutable $date) use (&$dates, $max, $limit, $start): bool {
            if (count($dates) >= $max || $date->gt($limit)) {
                return false;
            }
            if ($date->gte($start)) {
                $dates[] = $date->toDateString();
            }

            return true;
        };

        match ($rule['frequency']) {
            'daily' => $this->daily($start, $interval, $add),
            'weekly' => $this->weekly($start, $interval, $rule['weekdays'] ?: [$start->dayOfWeekIso], $limit, $add),
            'monthly' => $this->monthly($start, $interval, $add),
        };

        return $dates;
    }

    /**
     * UTC start and end of an occurrence on a local date.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function window(string $date, string $startTime, int $durationMinutes, string $timezone): array
    {
        $startsAt = CarbonImmutable::parse("{$date} {$startTime}", $timezone);

        return [$startsAt->utc(), $startsAt->addMinutes($durationMinutes)->utc()];
    }

    private function daily(CarbonImmutable $start, int $interval, \Closure $add): void
    {
        for ($date = $start; $add($date); $date = $date->addDays($interval)) {
            // $add collects the date and says when to stop.
        }
    }

    /**
     * @param  array<int, int>  $weekdays  ISO weekdays, Monday = 1
     */
    private function weekly(CarbonImmutable $start, int $interval, array $weekdays, CarbonImmutable $limit, \Closure $add): void
    {
        sort($weekdays);
        for ($week = $start->startOfWeek(CarbonImmutable::MONDAY); $week->lte($limit); $week = $week->addWeeks($interval)) {
            foreach ($weekdays as $weekday) {
                if (! $add($week->addDays($weekday - 1))) {
                    return;
                }
            }
        }
    }

    /**
     * Same day of the month as the start; short months use their last day.
     */
    private function monthly(CarbonImmutable $start, int $interval, \Closure $add): void
    {
        for ($step = 0; ; $step += $interval) {
            $month = $start->startOfMonth()->addMonthsNoOverflow($step);
            if (! $add($month->day(min($start->day, $month->daysInMonth)))) {
                return;
            }
        }
    }
}
