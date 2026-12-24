<?php

return [

    'neo_feeder' => [
        // Aksi tulis ke Neo Feeder (Insert/Update/Delete) sengaja mati sampai validasi & pratinjau tersedia.
        'push_enabled' => (bool) env('NEO_FEEDER_PUSH_ENABLED', false),
        // Hanya Insert/UpdateKelasKuliah (halaman Sync Kelas Kuliah).
        'push_kelas_enabled' => (bool) env('NEO_FEEDER_PUSH_KELAS_ENABLED', false),
        'push_pengajar_enabled' => (bool) env('NEO_FEEDER_PUSH_PENGAJAR_ENABLED', false),
        'push_peserta_enabled' => (bool) env('NEO_FEEDER_PUSH_PESERTA_ENABLED', false),
    ],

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

    'scopus' => [
        'api_key' => env('SCOPUS_API_KEY'),
    ],

    'public_website' => [
        // Key khusus konsumen website resmi (endpoint publik read-only SDGs). Wajib diisi di server.
        'key' => env('PUBLIC_WEBSITE_API_KEY'),
    ],

    'sinta' => [
        'api_token' => env('SINTA_API_TOKEN'),
    ],

    'google_workspace' => [
        'credentials_json' => env('GOOGLE_WORKSPACE_CREDENTIALS'), // Path to JSON file (e.g. storage/app/google-credentials.json)
        'admin_email' => env('GOOGLE_WORKSPACE_ADMIN_EMAIL'),      // Email of the G Suite admin user to impersonate
        'domain' => env('GOOGLE_WORKSPACE_DOMAIN'),
        'default_password' => env('GOOGLE_WORKSPACE_DEFAULT_PASSWORD'),
        'org_unit_path' => env('GOOGLE_WORKSPACE_OU_PATH'),
    ],

    'face_service' => [
        'url' => env('FACE_SERVICE_URL', 'http://127.0.0.1:8001'),
        'timeout' => env('FACE_SERVICE_TIMEOUT', 15),
        'min_similarity' => env('FACE_SERVICE_MIN_SIMILARITY', 0.68),
    ],

    'attendance_api' => [
        'key' => env('ATTENDANCE_API_KEY', 'indo_absen_sec_2026_x89a7f3d'),
    ],

    'holiday' => [
        'base_url' => env('HOLIDAY_API_BASE_URL', 'https://app.opica.id/api-libur'),
        'timeout' => env('HOLIDAY_API_TIMEOUT', 10),
    ],

    'turnstile' => [
        'secret' => env('TURNSTILE_SECRET'),
        // Daftar hostname FE yang diizinkan (dipisah koma). Entri dasar seperti
        // "ragispace.com" otomatis mencakup subdomain (sso., spmb., dst).
        'hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_HOSTNAMES', ''))
        ))),
    ],

    'expo' => [
        'push_endpoint' => env('EXPO_PUSH_ENDPOINT', 'https://exp.host/--/api/v2/push/send'),
    ],

    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials_path' => env('FCM_CREDENTIALS_PATH', env('GOOGLE_APPLICATION_CREDENTIALS')),
    ],

    'student_portal' => [
        'url' => env('STUDENT_PORTAL_URL', 'https://sso.poltekindonusa.ac.id'),
    ],

    'sikeu' => [
        'callback_token' => env('SIKEU_CALLBACK_TOKEN'),
        'btns_api_token' => env('API_TOKEN_BTNS', env('H2H_BTNS_API_TOKEN')),
        'btns_secret_key' => env('SECRET_KEY_BTNS', env('H2H_BTNS_SECRET_KEY')),
        'h2h' => [
            'mode' => env('SIKEU_H2H_MODE', 'bridge'),
            'base_url' => env('H2H_BTNS_BASE_URL', 'http://127.0.0.1:3002'),
            'bridge_url' => env('H2H_BRIDGE_URL', env('H2H_BTNS_BASE_URL')),
            'prefixes' => [
                'mahasiswa' => ['13'],
                'calon_mhs' => ['01'],
            ],
            'default_biller' => '31310',
            'default_channel' => '6017',
            'default_terminal' => 'TERM_BTNS',
        ],
        'midtrans' => [
            'server_key' => env('MIDTRANS_SERVER_KEY'),
            'client_key' => env('MIDTRANS_CLIENT_KEY'),
            'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
            'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
        ],
    ],

];
