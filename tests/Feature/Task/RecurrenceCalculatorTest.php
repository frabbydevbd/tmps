<?php

use App\Models\Task\TaskRecurrence;
use App\Services\Task\RecurrenceCalculator;
use Carbon\CarbonImmutable;

function rule(array $attributes): TaskRecurrence
{
    return new TaskRecurrence([
        'interval' => 1,
        'end_type' => 'never',
        'timezone' => 'UTC',
        ...$attributes,
    ]);
}

function upcoming(TaskRecurrence $rule, string $after, int $count = 5, int $soFar = 1): array
{
    return (new RecurrenceCalculator)->preview($rule, CarbonImmutable::parse($after), $soFar, $count);
}

test('daily rules step by the interval from the start date', function () {
    $rule = rule(['frequency' => 'daily', 'interval' => 3, 'start_date' => '2026-11-01']);

    expect(upcoming($rule, '2026-11-01', 3))->toBe(['2026-11-04', '2026-11-07', '2026-11-10'])
        ->and(upcoming($rule, '2026-11-05', 1))->toBe(['2026-11-07']);
});

test('weekly rules use the chosen weekdays every n weeks', function () {
    // 2026-11-02 is a Monday.
    $rule = rule(['frequency' => 'weekly', 'interval' => 2, 'weekdays' => [1, 3], 'start_date' => '2026-11-02']);

    expect(upcoming($rule, '2026-11-02', 4))->toBe(['2026-11-04', '2026-11-16', '2026-11-18', '2026-11-30']);
});

test('monthly rules fall back to the last day of short months', function () {
    $rule = rule(['frequency' => 'monthly', 'month_day' => 31, 'start_date' => '2027-12-31']);

    expect(upcoming($rule, '2027-12-31', 3))->toBe(['2028-01-31', '2028-02-29', '2028-03-31'])
        ->and(upcoming(rule(['frequency' => 'monthly', 'month_day' => 31, 'start_date' => '2026-12-31']), '2026-12-31', 2))
        ->toBe(['2027-01-31', '2027-02-28']);
});

test('monthly rules respect the interval', function () {
    $rule = rule(['frequency' => 'monthly', 'interval' => 3, 'month_day' => 15, 'start_date' => '2026-01-15']);

    expect(upcoming($rule, '2026-01-15', 3))->toBe(['2026-04-15', '2026-07-15', '2026-10-15']);
});

test('yearly rules on 29 February use 28 February in other years', function () {
    $rule = rule(['frequency' => 'yearly', 'start_date' => '2028-02-29']);

    expect(upcoming($rule, '2028-02-29', 4))->toBe(['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29']);
});

test('end conditions stop the series', function () {
    $until = rule(['frequency' => 'daily', 'start_date' => '2026-11-01', 'end_type' => 'until', 'end_date' => '2026-11-03']);
    $count = rule(['frequency' => 'daily', 'start_date' => '2026-11-01', 'end_type' => 'count', 'max_occurrences' => 3]);

    expect(upcoming($until, '2026-11-01'))->toBe(['2026-11-02', '2026-11-03'])
        ->and(upcoming($count, '2026-11-01'))->toBe(['2026-11-02', '2026-11-03']);
});

test('a date before the start returns the first occurrence', function () {
    $rule = rule(['frequency' => 'weekly', 'weekdays' => [5], 'start_date' => '2026-11-02']);

    expect((new RecurrenceCalculator)->nextAfter($rule, CarbonImmutable::parse('2026-10-01'))->toDateString())->toBe('2026-11-06');
});
