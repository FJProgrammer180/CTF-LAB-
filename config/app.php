<?php

declare(strict_types=1);

use CyberLab\Support\Env;

return [
    'name'     => Env::get('APP_NAME', 'CyberLab') ?? 'CyberLab',
    'tagline'  => 'Cybersecurity & CTF Workstation',
    'version'  => '4.0.0',
    'env'      => Env::get('APP_ENV', 'production') ?? 'production',
    'debug'    => Env::bool('APP_DEBUG', false),
    'url'      => rtrim((string) (Env::get('APP_URL', '') ?? ''), '/'),
    'timezone' => Env::get('APP_TIMEZONE', 'Asia/Jakarta') ?? 'Asia/Jakarta',

    'session' => [
        'name'             => Env::get('SESSION_NAME', 'cyberlab_session') ?? 'cyberlab_session',
        'idle_timeout'     => Env::int('SESSION_IDLE_TIMEOUT', 7200),
        'absolute_timeout' => Env::int('SESSION_ABSOLUTE_TIMEOUT', 43200),
        'secure'           => Env::bool('SESSION_SECURE_COOKIE', false),
        'samesite'         => 'Lax',
        'httponly'         => true,
    ],

    'security' => [
        'login_max_attempts'      => Env::int('LOGIN_MAX_ATTEMPTS', 5),
        'login_window_seconds'    => Env::int('LOGIN_WINDOW_SECONDS', 900),
        'login_lockout_seconds'   => Env::int('LOGIN_LOCKOUT_SECONDS', 900),
        'login_ip_max_attempts'   => Env::int('LOGIN_IP_MAX_ATTEMPTS', 20),
        'register_ip_max_attempts' => Env::int('REGISTER_IP_MAX_ATTEMPTS', 20),
        'register_max_attempts'   => Env::int('REGISTER_MAX_ATTEMPTS', 8),
        'register_window_seconds' => Env::int('REGISTER_WINDOW_SECONDS', 3600),
    ],

    'local_import' => [
        // Kunci localStorage yang dipakai UI versi lama.
        'storage_keys' => ['cyberlab_progress_v3', 'cyberlab_progress_v2', 'cyberlab_progress'],
        'backup_key'   => 'cyberlab_progress_backup_v1',
        'max_items'    => 200,
    ],
];
