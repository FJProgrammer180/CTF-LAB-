<?php

declare(strict_types=1);

use CyberLab\Support\Env;

/**
 * Konfigurasi database.
 *
 * Semua nilai dibaca dari environment variable (.env atau environment proses).
 * File ini TIDAK boleh memuat kredensial produksi secara hard-coded.
 *
 * DB_DRIVER=mysql  -> MySQL 8 / MariaDB 10.6+ (default, pemakaian lokal)
 * DB_DRIVER=pgsql  -> PostgreSQL 14+ (Supabase, Neon, RDS, dsb.)
 */

$driver = strtolower(trim((string) (Env::get('DB_DRIVER', 'mysql') ?? 'mysql')));
$driver = in_array($driver, ['pgsql', 'postgres', 'postgresql'], true) ? 'pgsql' : 'mysql';

return [
    'driver'   => $driver,
    'host'     => Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1',
    'port'     => Env::int('DB_PORT', $driver === 'pgsql' ? 5432 : 3306),
    'name'     => Env::get('DB_NAME', 'cyberlab_db') ?? 'cyberlab_db',
    'user'     => Env::get('DB_USER', '') ?? '',
    'password' => Env::get('DB_PASSWORD', '') ?? '',
    'charset'  => Env::get('DB_CHARSET', $driver === 'pgsql' ? 'utf8' : 'utf8mb4')
        ?? ($driver === 'pgsql' ? 'utf8' : 'utf8mb4'),
    'socket'   => Env::get('DB_SOCKET'),
    // Postgres: require (Supabase/Neon), verify-full, disable, dsb.
    'sslmode'  => Env::get('DB_SSLMODE', '') ?? '',
    // Postgres: schema non-public, mis. `cyberlab` pada proyek bersama.
    'schema'   => Env::get('DB_SCHEMA', '') ?? '',
];
