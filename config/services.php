<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // NOTIF-02: web push to staff phones. Keys are made with `php artisan push:keys` and kept only in .env.
    /*
     * ATT-01: the Hikvision clock terminal pushes clock-ins to /webhooks/attendance/hikvision/{token}
     * ("HTTP Listening" on the device). Off until the on-site test passes (docs/HIKVISION_POC.md).
     * The token is a long random secret; the serial is stored on every punch from this terminal.
     */
    'hikvision' => [
        'enabled' => (bool) env('HIKVISION_PUSH_ENABLED', false),
        'token' => env('HIKVISION_PUSH_TOKEN'),
        'device_serial' => env('HIKVISION_DEVICE_SERIAL'),
    ],

    'webpush' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', env('APP_URL')),
    ],

    // MP-04, PEND-19: Firebase Cloud Messaging for the staff phone app. The service-account key stays out of every
    // repo: a file path on the laptop, or the whole JSON base64-encoded in a Cloud secret. Unset = log driver.
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials_path' => env('FCM_CREDENTIALS_PATH'),
        'credentials_base64' => env('FCM_CREDENTIALS_BASE64'),
    ],

];
