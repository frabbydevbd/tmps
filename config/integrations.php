<?php

/*
|--------------------------------------------------------------------------
| Integration settings
|--------------------------------------------------------------------------
|
| Third-party credentials and options that admins can change from the
| portal (Settings > Integrations) instead of editing .env. A value saved
| there is stored encrypted in `integration_settings` and applied over the
| `config` path below on every request, queued job and command; a field left
| empty falls back to the .env value. Only the paths listed here can be set.
|
| To make a new integration editable, add a group here and read its values
| through config() as usual. Field options:
|   label, config (dot path), type (text|email|url|number|boolean|select|textarea),
|   secret (never sent back to the browser), help, placeholder,
|   options (for select), rules (extra validation rules).
| A group lists the fields it needs in `required` to count as configured,
| `test` names the connection check in IntegrationConnectionTester, and
| `off_when` marks a field value that switches the integration off.
|
*/

return [

    'mail' => [
        'label' => 'Email (SMTP)',
        'description' => 'Sends password resets, welcome emails and meeting invitations.',
        'icon' => 'tabler-mail',
        'test' => 'mail',
        'required' => ['host', 'port', 'from_address'],
        'off_when' => [
            'field' => 'mailer',
            'value' => 'log',
            'message' => 'Delivery is set to "Write to the log only", so no email leaves the server. Choose "Send through SMTP" to turn email on.',
        ],
        'fields' => [
            'mailer' => [
                'label' => 'Delivery',
                'config' => 'mail.default',
                'type' => 'select',
                'options' => [
                    'smtp' => 'Send through SMTP',
                    'log' => 'Write to the log only (nothing is sent)',
                ],
            ],
            'host' => [
                'label' => 'SMTP host',
                'config' => 'mail.mailers.smtp.host',
                'type' => 'text',
                'placeholder' => 'smtp.gmail.com',
            ],
            'port' => [
                'label' => 'Port',
                'config' => 'mail.mailers.smtp.port',
                'type' => 'number',
                'placeholder' => '587',
                'rules' => ['integer', 'between:1,65535'],
            ],
            'scheme' => [
                'label' => 'Encryption',
                'config' => 'mail.mailers.smtp.scheme',
                'type' => 'select',
                'options' => [
                    'smtp' => 'STARTTLS (usually port 587)',
                    'smtps' => 'SSL/TLS (usually port 465)',
                ],
                'help' => 'Leave empty to pick it from the port.',
            ],
            'username' => [
                'label' => 'Username',
                'config' => 'mail.mailers.smtp.username',
                'type' => 'text',
            ],
            'password' => [
                'label' => 'Password',
                'config' => 'mail.mailers.smtp.password',
                'type' => 'text',
                'secret' => true,
                'help' => 'For Gmail, use an app password.',
            ],
            'from_address' => [
                'label' => 'From address',
                'config' => 'mail.from.address',
                'type' => 'email',
                'placeholder' => 'no-reply@company.com',
            ],
            'from_name' => [
                'label' => 'From name',
                'config' => 'mail.from.name',
                'type' => 'text',
            ],
        ],
    ],

    'zoom' => [
        'label' => 'Zoom',
        'description' => 'Creates Zoom calls for online meetings.',
        'icon' => 'tabler-video',
        'test' => 'zoom',
        'required' => ['account_id', 'client_id', 'client_secret'],
        'fields' => [
            'account_id' => [
                'label' => 'Account ID',
                'config' => 'services.zoom.account_id',
                'type' => 'text',
                'help' => 'From a Server-to-Server OAuth app in the Zoom App Marketplace.',
            ],
            'client_id' => [
                'label' => 'Client ID',
                'config' => 'services.zoom.client_id',
                'type' => 'text',
            ],
            'client_secret' => [
                'label' => 'Client secret',
                'config' => 'services.zoom.client_secret',
                'type' => 'text',
                'secret' => true,
            ],
            'host_email' => [
                'label' => 'Fallback host email',
                'config' => 'services.zoom.host_email',
                'type' => 'email',
                'help' => 'Hosts the call when the organizer has no user in the Zoom account.',
            ],
            'host_as_organizer' => [
                'label' => 'Host calls as the meeting organizer when possible',
                'config' => 'services.zoom.host_as_organizer',
                'type' => 'boolean',
            ],
        ],
    ],

    'google_meet' => [
        'label' => 'Google Meet & Calendar',
        'description' => 'Creates Google Meet calls and puts meetings in people\'s Google Calendars.',
        'icon' => 'tabler-brand-google',
        'test' => 'googleMeet',
        'required' => ['credentials'],
        'fields' => [
            'credentials' => [
                'label' => 'Service account key (JSON)',
                'config' => 'services.google_meet.credentials',
                'type' => 'textarea',
                'secret' => true,
                'placeholder' => '{"type": "service_account", "client_email": "...", "private_key": "..."}',
                'help' => 'Paste the whole key file. The account needs domain-wide delegation for the calendar.events scope.',
                'rules' => ['json'],
            ],
            'calendar_user' => [
                'label' => 'Fallback calendar user',
                'config' => 'services.google_meet.calendar_user',
                'type' => 'email',
                'help' => 'Events go on this Workspace user\'s calendar when the organizer is outside the domain.',
            ],
            'send_updates' => [
                'label' => 'Email guests about changes',
                'config' => 'services.google_meet.send_updates',
                'type' => 'select',
                'options' => [
                    'all' => 'Everyone',
                    'externalOnly' => 'Only people outside the Workspace',
                    'none' => 'Nobody',
                ],
                'as_organizer' => [
                    'label' => 'Put events on the organizer\'s calendar when possible',
                    'config' => 'services.google_meet.as_organizer',
                    'type' => 'boolean',
                ],
                'sync_all_meetings' => [
                    'label' => 'Add every meeting to its people\'s Google Calendars',
                    'config' => 'services.google_meet.sync_all_meetings',
                    'type' => 'boolean',
                    'help' => 'Includes in-person meetings and meetings with a pasted link, not only Google Meet calls.',
                ],
            ],
        ],
    ],

    'slack' => [
        'label' => 'Slack error alerts',
        'description' => 'Posts server errors to a Slack channel when debug mode is off.',
        'icon' => 'tabler-brand-slack',
        'test' => 'slack',
        'required' => ['webhook_url'],
        'fields' => [
            'webhook_url' => [
                'label' => 'Incoming webhook URL',
                'config' => 'logging.channels.slack.url',
                'type' => 'url',
                'secret' => true,
                'placeholder' => 'https://hooks.slack.com/services/...',
            ],
            'username' => [
                'label' => 'Bot name',
                'config' => 'logging.channels.slack.username',
                'type' => 'text',
            ],
        ],
    ],

    'sso' => [
        'label' => 'Single sign-on (CIT SSO)',
        'description' => 'Lets employees sign in with the company SSO account.',
        'icon' => 'tabler-key',
        'test' => null,
        'required' => ['app_uri', 'client_id', 'client_secret', 'redirect_uri'],
        'fields' => [
            'app_uri' => [
                'label' => 'SSO server URL',
                'config' => 'citsso.app_uri',
                'type' => 'url',
            ],
            'client_id' => [
                'label' => 'Client ID',
                'config' => 'citsso.client_id',
                'type' => 'text',
            ],
            'client_secret' => [
                'label' => 'Client secret',
                'config' => 'citsso.client_secret',
                'type' => 'text',
                'secret' => true,
            ],
            'redirect_uri' => [
                'label' => 'Redirect URL',
                'config' => 'citsso.redirect_uri',
                'type' => 'url',
                'help' => 'The portal page the SSO server sends people back to after sign-in.',
            ],
        ],
    ],

];
