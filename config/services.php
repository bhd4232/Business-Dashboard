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

    'meta' => [
        'graph_api_version' => env('META_GRAPH_API_VERSION', 'v25.0'),
        'max_media_bytes' => (int) env('META_MAX_MEDIA_BYTES', 26214400),
    ],

    // Resellers' stores open at "<label>.<this domain>" (App\Support\StorxStoreAddress).
    'storx' => [
        'domain' => env('STORX_DOMAIN', 'storx.cc'),
        // Where a reseller points their own domain. Empty: the store's own StorX address. Behind a proxy that can not take
        // other people's names (Cloudflare proxied records), a host that reaches the server directly, or the
        // Cloudflare for SaaS fallback host (portal docs/06-OWN-DOMAIN-PLAN.md).
        'domain_target' => env('STORX_DOMAIN_TARGET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
