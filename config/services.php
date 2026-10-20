<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Video calls created automatically for meetings. One shared account per
    | provider; a provider without credentials is not offered in the portal.
    */

    // A Zoom Server-to-Server OAuth app. Meetings are hosted by the organizer
    // when they have a user in the Zoom account, otherwise by host_email.
    'zoom' => [
        'account_id' => env('ZOOM_ACCOUNT_ID'),
        'client_id' => env('ZOOM_CLIENT_ID'),
        'client_secret' => env('ZOOM_CLIENT_SECRET'),
        'host_email' => env('ZOOM_HOST_EMAIL'),
        'host_as_organizer' => (bool) env('ZOOM_HOST_AS_ORGANIZER', true),
        'base_url' => env('ZOOM_BASE_URL', 'https://api.zoom.us/v2'),
        'oauth_url' => env('ZOOM_OAUTH_URL', 'https://zoom.us/oauth/token'),
    ],

    // A Google Workspace service account with domain-wide delegation for the
    // calendar.events scope. Events go on the organizer's calendar when they
    // are in the Workspace domain, otherwise on calendar_user's. It runs
    // Google Meet calls and, with sync_all_meetings, puts every meeting
    // (in person or online) in its people's Google Calendars.
    'google_meet' => [
        'credentials' => env('GOOGLE_MEET_CREDENTIALS'),
        'sync_all_meetings' => (bool) env('GOOGLE_CALENDAR_SYNC_ALL_MEETINGS', true),
        'calendar_user' => env('GOOGLE_MEET_CALENDAR_USER'),
        'as_organizer' => (bool) env('GOOGLE_MEET_AS_ORGANIZER', true),
        'send_updates' => env('GOOGLE_MEET_SEND_UPDATES', 'all'),
        'token_url' => env('GOOGLE_MEET_TOKEN_URL', 'https://oauth2.googleapis.com/token'),
        'calendar_url' => env('GOOGLE_MEET_CALENDAR_URL', 'https://www.googleapis.com/calendar/v3'),
    ],

];
