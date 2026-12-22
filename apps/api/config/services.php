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
    |--------------------------------------------------------------------------
    | Campus SSO
    |--------------------------------------------------------------------------
    |
    | Endpoint login SSO kampus. Request dikirim dengan header X-API-Key dan
    | body berisi username + password. Nama field body dapat diubah lewat
    | CAMPUS_SSO_USERNAME_FIELD / CAMPUS_SSO_PASSWORD_FIELD bila endpoint
    | kampus memakai nama lain (mis. email).
    |
    */

    'campus_sso' => [
        'url' => env('CAMPUS_SSO_URL', 'https://unpas.dev/api/sso/login'),
        'api_key' => env('CAMPUS_SSO_API_KEY'),
        'timeout' => (int) env('CAMPUS_SSO_TIMEOUT', 10),
        'username_field' => env('CAMPUS_SSO_USERNAME_FIELD', 'username'),
        'password_field' => env('CAMPUS_SSO_PASSWORD_FIELD', 'password'),
        'auto_create' => filter_var(env('CAMPUS_SSO_AUTO_CREATE', false), FILTER_VALIDATE_BOOLEAN),
        'default_role' => env('CAMPUS_SSO_DEFAULT_ROLE', 'uploader'),
    ],

];
