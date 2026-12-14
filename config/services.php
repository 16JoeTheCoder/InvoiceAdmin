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

    // Cloudflare Access in front of the ERP: Google sign-in via Access, allowed list = active ERP users.
    'cloudflare_access' => [
        'team_domain' => env('CF_ACCESS_TEAM_DOMAIN'), // e.g. builtbyjosef.cloudflareaccess.com
        'aud' => env('CF_ACCESS_AUD'),                 // the Access application's AUD tag
        'account_id' => env('CF_ACCESS_ACCOUNT_ID'),
        'group_id' => env('CF_ACCESS_GROUP_ID'),
        'group_name' => env('CF_ACCESS_GROUP_NAME', 'erp-users'),
        'api_token' => env('CF_ACCESS_API_TOKEN'),     // scoped to "Access: Groups Write" only; server .env only
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
