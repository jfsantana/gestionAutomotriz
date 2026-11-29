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

    'turnstile' => [
        'key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    'commercial_contact' => [
        'email' => env('COMMERCIAL_CONTACT_EMAIL', 'venecode.contact@gmail.com'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL').'/auth/google/callback'),
    ],

    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v25.0'),
        'authentication_template' => env('WHATSAPP_AUTH_TEMPLATE'),
        'language' => env('WHATSAPP_AUTH_LANGUAGE', 'es'),
        'notification_language' => env('WHATSAPP_TPL_LANG', 'es_MX'),
        'templates' => [
            'account_changed' => env('WHATSAPP_TPL_CAMBIO_CUENTA'),
            'maintenance_created' => env('WHATSAPP_TPL_NUEVO_MANT'),
            'maintenance_reminder' => env('WHATSAPP_TPL_RECORDATORIO_MANT'),
            'subscription_expiring' => env('WHATSAPP_TPL_VENCIMIENTO_SUSC'),
        ],
    ],

];
