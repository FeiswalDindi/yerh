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

    'moodle' => [
        'url' => env('MOODLE_URL'),
        'token' => env('MOODLE_TOKEN'),
        'sso_secret' => env('MOODLE_SSO_SECRET'),
        'user_auth' => env('MOODLE_USER_AUTH', 'manual'),
        'student_role_id' => (int) env('MOODLE_STUDENT_ROLE_ID', 5),
        'mentor_role_id' => (int) env('MOODLE_MENTOR_ROLE_ID', 4),
    ],

    'iomad' => [
        'url' => env('IOMAD_URL'),
        'token' => env('IOMAD_TOKEN'),
        'sso_secret' => env('IOMAD_SSO_SECRET', ''),
        'base_domain' => env('IOMAD_BASE_DOMAIN', 'feiso.me'),
        'scheme' => env('IOMAD_SCHEME', 'https'),
        'port' => env('IOMAD_PORT', ''),
        'user_auth' => env('IOMAD_USER_AUTH', 'manual'),
        'default_country' => env('IOMAD_DEFAULT_COUNTRY', 'KE'),
        'default_city' => env('IOMAD_DEFAULT_CITY', 'Nairobi'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/api/v1/auth/google/callback'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
