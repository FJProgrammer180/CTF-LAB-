<?php

declare(strict_types=1);

use CyberLab\Support\Env;

/**
 * Konfigurasi database.
 *
 * Semua nilai dibaca dari environment variable (.env atau environment proses).
 * File ini TIDAK boleh memuat kredensial produksi secara hard-coded.
 */
return [
    'host'     => Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1',
    'port'     => Env::int('DB_PORT', 3306),
    'name'     => Env::get('DB_NAME', 'cyberlab_db') ?? 'cyberlab_db',
    'user'     => Env::get('DB_USER', '') ?? '',
    'password' => Env::get('DB_PASSWORD', '') ?? '',
    'charset'  => Env::get('DB_CHARSET', 'utf8mb4') ?? 'utf8mb4',
    'socket'   => Env::get('DB_SOCKET'),
];
