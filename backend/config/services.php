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

    // ধাপ ৫: অনলাইন পেমেন্ট। টেস্ট গেটওয়ে (আসল টাকা ছাড়া "সফল/ব্যর্থ" বোতাম) — আসল সার্ভারে কখনো চালু নয়
    'payment' => [
        'test_gateway' => (bool) env('PAYMENT_TEST_GATEWAY', false),
    ],

    // ফেজ ৩: এই সার্ভারের FreeRADIUS। deploy/ubuntu/radius.sh বসায়; খালি থাকলে RADIUS নেই
    'radius' => [
        'host' => env('RADIUS_HOST', '127.0.0.1'),
        'port' => (int) env('RADIUS_PORT', 1812),
        'secret' => env('RADIUS_STATUS_SECRET'),
    ],

];
