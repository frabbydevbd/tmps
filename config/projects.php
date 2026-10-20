<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Health rules
    |--------------------------------------------------------------------------
    |
    | Thresholds behind project health. Every rule that fires is listed with
    | the project so its health can be checked by hand; the worst severity
    | wins. Closed and archived projects have no health. Raise the version
    | whenever a rule changes so old screenshots can be explained.
    |
    */

    // Currency for new budgets; each project keeps the one it was budgeted in.
    'currency' => env('PROJECT_CURRENCY', 'BDT'),

    // Most projects the portfolio weighs at once; it says when it hit the limit.
    'portfolio_limit' => (int) env('PROJECT_PORTFOLIO_LIMIT', 2000),

    'health' => [
        'version' => 1,
        // Ending within this many days with less than this share done.
        'ending_soon_days' => (int) env('PROJECT_HEALTH_ENDING_SOON_DAYS', 14),
        'ending_soon_min_percent' => (int) env('PROJECT_HEALTH_ENDING_SOON_MIN_PERCENT', 70),
        // Time used minus work done, in percentage points.
        'schedule_variance_points' => (int) env('PROJECT_HEALTH_SCHEDULE_VARIANCE_POINTS', 25),
        // A milestone this many days late makes the project off track.
        'milestone_off_track_days' => (int) env('PROJECT_HEALTH_MILESTONE_OFF_TRACK_DAYS', 7),
        // Spending at or above this share of the budget is off track (100% is at risk).
        'over_budget_off_track_percent' => (int) env('PROJECT_HEALTH_OVER_BUDGET_OFF_TRACK_PERCENT', 110),
    ],

];
