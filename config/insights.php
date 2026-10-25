<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rules version
    |--------------------------------------------------------------------------
    |
    | Shown with every suggestion, summary and risk. Raise it when a rule below
    | (or its logic) changes, so results can be traced to the rules that made them.
    |
    */

    'rules_version' => 1,

    /*
    |--------------------------------------------------------------------------
    | Risk rules
    |--------------------------------------------------------------------------
    |
    | overdue_priority: open tasks at or above this priority (3 = High) that are
    | past due. blocked_days: open tasks waiting on an open task for this long.
    | inactive_days: in-progress tasks nobody changed for this long.
    | milestone_soon_days / milestone_open_percent: a milestone due within the
    | days with more than this share of its tasks still open (late milestones
    | are always a risk). over_capacity_percent: people planned above this share
    | of their capacity this week.
    |
    */

    'risks' => [
        'overdue_priority' => (int) env('RISK_OVERDUE_PRIORITY', 3),
        'blocked_days' => (int) env('RISK_BLOCKED_DAYS', 3),
        'inactive_days' => (int) env('RISK_INACTIVE_DAYS', 7),
        'milestone_soon_days' => (int) env('RISK_MILESTONE_SOON_DAYS', 7),
        'milestone_open_percent' => (int) env('RISK_MILESTONE_OPEN_PERCENT', 50),
        'over_capacity_percent' => (int) env('RISK_OVER_CAPACITY_PERCENT', 110),
        'per_rule_limit' => 200,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduling
    |--------------------------------------------------------------------------
    |
    | How far ahead free time is looked for, and the least free time on a day
    | worth planning work into.
    |
    */

    'scheduling' => [
        'horizon_days' => 60,
        'min_free_minutes' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Workload recommendations
    |--------------------------------------------------------------------------
    |
    | At most this many suggestions, and a receiver is not filled beyond this
    | share of their capacity.
    |
    */

    'recommendations' => [
        'limit' => 20,
        'receiver_max_percent' => 85,
    ],

];
