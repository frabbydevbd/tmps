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

    /*
    |--------------------------------------------------------------------------
    | Follow-up
    |--------------------------------------------------------------------------
    |
    | Overdue action items are escalated level by level once they are the given
    | number of days late. Level 1 tells the owner; later levels also tell the
    | meeting organizer, chair and the owner's department heads, but only those
    | who can open the meeting. An item deferred this many times or more counts
    | as repeatedly deferred.
    |
    */

    'follow_up' => [
        'escalation_levels' => [
            1 => ['after_days' => (int) env('MEETING_ESCALATE_OWNER_AFTER_DAYS', 1), 'notify_managers' => false],
            2 => ['after_days' => (int) env('MEETING_ESCALATE_MANAGERS_AFTER_DAYS', 3), 'notify_managers' => true],
        ],
        'repeated_deferral_count' => (int) env('MEETING_REPEATED_DEFERRAL_COUNT', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Feedback
    |--------------------------------------------------------------------------
    |
    | Days after a meeting ends during which participants may give or change
    | their feedback.
    |
    */

    'feedback_window_days' => (int) env('MEETING_FEEDBACK_WINDOW_DAYS', 14),

];
