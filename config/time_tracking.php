<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Timer
    |--------------------------------------------------------------------------
    |
    | A stopped timer logs its time rounded up to this many minutes; under a
    | minute logs nothing. The entry is dated on the day the timer started,
    | in the timezone the browser sends (the app timezone otherwise).
    |
    */

    'timer_round_to_minutes' => max(1, (int) env('TIMER_ROUND_TO_MINUTES', 1)),

];
