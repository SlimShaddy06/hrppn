<?php

return [
    'name' => 'HRPPN',

    'organization' => [
        'parent_code' => 'PPN',
        'state_code' => 'TRG',
        'default_weekend_days' => ['friday', 'saturday'],
    ],

    'formatting' => [
        'date' => 'd/m/Y',
        'datetime' => 'd/m/Y H:i',
        'currency' => 'MYR',
        'currency_symbol' => 'RM',
    ],

    'locales' => [
        'ms' => 'Bahasa Melayu',
        'en' => 'English',
    ],

    'attendance' => [
        'reverse_geocode_enabled' => (bool) env('ATTENDANCE_REVERSE_GEOCODE', true),
        'geo_cache_store' => (string) env('ATTENDANCE_GEO_CACHE_STORE', 'file'),
    ],

    'security' => [
        'session_timeout_minutes' => (int) env('HRPPN_SESSION_TIMEOUT_MINUTES', 30),
        'login_max_attempts' => (int) env('HRPPN_LOGIN_MAX_ATTEMPTS', 5),
        'login_decay_seconds' => (int) env('HRPPN_LOGIN_DECAY_SECONDS', 60),
        'password_min_length' => 10,
        'enable_2fa' => (bool) env('HRPPN_ENABLE_2FA', false),
        'enforce_2fa' => (bool) env('HRPPN_ENFORCE_2FA', false),
        'mandatory_2fa_roles' => [
            'super_admin',
            'hr_ppn',
            'branch_admin',
        ],
    ],
];
