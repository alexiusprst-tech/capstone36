<?php

return [

    'jira' => [
        'host' => env('JIRA_HOST', ''),
        'email' => env('JIRA_USER_EMAIL'),
        'token' => env('JIRA_API_TOKEN'),
        'project_key' => env('JIRA_PROJECT_KEY'),
    ],

    'invoice' => ['soffice' => env('INVOICE_SOFFICE')],

    'mailtrap_sandbox' => [
        'token' => env('MAILTRAP_SANDBOX_TOKEN'),
        'inbox_id' => env('MAILTRAP_SANDBOX_INBOX_ID'),
    ],

    'mailtrap_demo' => [
        'use_default' => env('INVOICE_USE_DEFAULT_RECIPIENT', false),
        'recipient' => env('MAILTRAP_DEMO_RECIPIENT'),
        'token' => env('MAILTRAP_DEMO_TOKEN'),
    ],

    'midtrans' => [
        'manual_demo' => filter_var(env('INVOICE_MANUAL_DEMO', false), FILTER_VALIDATE_BOOL),
        'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL),
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
        'va_expiry_minutes' => (int) env('MIDTRANS_VA_EXPIRY_MINUTES', 1440),
        'qris_expiry_minutes' => (int) env('MIDTRANS_QRIS_EXPIRY_MINUTES', 30),
    ],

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

];
