<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Conflict policy
    |--------------------------------------------------------------------------
    |
    | What happens when a participant already has a meeting at the chosen time.
    | "warn" saves the meeting and reports the overlaps; "block" refuses it.
    |
    */

    'conflict_policy' => env('MEETING_CONFLICT_POLICY', 'warn'),

    /*
    |--------------------------------------------------------------------------
    | Reminders
    |--------------------------------------------------------------------------
    |
    | Minutes before the start at which participants get a reminder email.
    |
    */

    'reminder_minutes' => (int) env('MEETING_REMINDER_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Minutes
    |--------------------------------------------------------------------------
    |
    | When true, minutes are submitted and approved only once every action
    | item has an owner and a due date.
    |
    */

    'minutes' => [
        'require_action_owners' => (bool) env('MEETING_MINUTES_REQUIRE_ACTION_OWNERS', true),
    ],

];
