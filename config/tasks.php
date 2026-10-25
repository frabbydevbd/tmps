<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attachments
    |--------------------------------------------------------------------------
    |
    | Files are kept on a private disk and served only through the API after
    | the task's access check. Types that a browser could run (HTML, SVG,
    | scripts) are not accepted.
    |
    */

    'attachments' => [
        'disk' => env('TASK_ATTACHMENT_DISK', 'local'),
        'max_kb' => (int) env('TASK_ATTACHMENT_MAX_KB', 20480),
        'max_per_task' => (int) env('TASK_ATTACHMENT_MAX_PER_TASK', 100),
        'extensions' => [
            'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv', 'md',
            'png', 'jpg', 'jpeg', 'gif', 'webp', 'zip',
        ],
        // Shown in the browser instead of downloaded.
        'inline_extensions' => ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp'],
    ],

];
