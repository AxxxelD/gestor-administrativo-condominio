<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Servicios externos
    |--------------------------------------------------------------------------
    |
    | Credenciales de servicios como Resend, Postmark y AWS. Este archivo ofrece una ubicación común para que los paquetes encuentren su configuración.
    |
    */

    'exchange_rates' => [
        'ca_bundle' => env('EXCHANGE_RATE_CA_BUNDLE'),
    ],

    'gmail' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'ca_bundle' => env('GOOGLE_CA_BUNDLE', env('EXCHANGE_RATE_CA_BUNDLE')),
    ],

    'backups' => [
        'path' => env('BACKUP_PATH'),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
        'mysqldump_binary' => env('MYSQLDUMP_PATH'),
    ],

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
