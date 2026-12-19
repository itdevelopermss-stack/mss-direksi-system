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

    // PT MSS SSO Induk / mss-integrated-system (Authorization Code Flow server-to-server)
    'sso' => [
        'url' => rtrim((string) env('SSO_URL', ''), '/'),
        'system_slug' => env('SSO_SYSTEM_SLUG', 'direksi'),
        'secret' => env('SSO_SECRET'),
        'timeout' => (int) env('SSO_TIMEOUT', 10),
        'connect_timeout' => (int) env('API_CONNECT_TIMEOUT', 3),
    ],

    // Aplikasi MSS Marketing: dokumen yang menunggu keputusan Direktur (menu Approval). Secret = DIREKSI_API_SECRET di Marketing.
    'marketing' => [
        'url' => rtrim((string) env('MARKETING_API_URL', ''), '/'),
        'secret' => env('MARKETING_API_SECRET'),
        'timeout' => (int) env('MARKETING_API_TIMEOUT', 10),
        // Batas tersambung (DNS + TCP + TLS) saja; server yang tidak terjangkau gagal cepat, tidak menunggu timeout penuh
        'connect_timeout' => (int) env('API_CONNECT_TIMEOUT', 3),
    ],

    // Aplikasi MSS Finance: angka utama untuk menu Ringkasan Divisi. Secret = DIREKSI_API_SECRET di Finance.
    'finance' => [
        'url' => rtrim((string) env('FINANCE_API_URL', ''), '/'),
        'secret' => env('FINANCE_API_SECRET'),
        // Menghitung outstanding (termasuk laporan reseller dari Billing) bisa butuh beberapa detik saat cache-nya habis
        'timeout' => (int) env('FINANCE_API_TIMEOUT', 15),
        'connect_timeout' => (int) env('API_CONNECT_TIMEOUT', 3),
    ],

    // Aplikasi MSS HR: angka utama untuk menu Ringkasan Divisi. Secret = DIREKSI_API_SECRET di HR.
    'hr' => [
        'url' => rtrim((string) env('HR_API_URL', ''), '/'),
        'secret' => env('HR_API_SECRET'),
        'timeout' => (int) env('HR_API_TIMEOUT', 10),
        'connect_timeout' => (int) env('API_CONNECT_TIMEOUT', 3),
    ],

];
