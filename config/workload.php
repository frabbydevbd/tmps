<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default capacity
    |--------------------------------------------------------------------------
    |
    | Used for employees without a capacity record effective on a given day.
    | Working days are ISO weekday numbers (1 = Monday ... 7 = Sunday); the
    | default week runs Saturday to Thursday with Friday off.
    |
    */

    'default_daily_minutes' => (int) env('WORKLOAD_DEFAULT_DAILY_MINUTES', 480),

    'default_working_days' => [6, 7, 1, 2, 3, 4],

    /*
    |--------------------------------------------------------------------------
    | Week start
    |--------------------------------------------------------------------------
    |
    | ISO weekday the workload week starts on (6 = Saturday).
    |
    */

    'week_starts_on' => 6,

    /*
    |--------------------------------------------------------------------------
    | Load thresholds
    |--------------------------------------------------------------------------
    |
    | At or above busy_percent a person is shown as nearly full; above 100%
    | they are over capacity.
    |
    */

    'busy_percent' => 85,

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    */

    'max_window_days' => 62,

    'max_employees' => 500,

];
