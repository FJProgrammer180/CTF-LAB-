<?php

declare(strict_types=1);

namespace CyberLab\Support;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Kegagalan koneksi database.
 *
 * Pesan yang dilempar ke lapisan atas bersifat generik; detail teknis
 * hanya ditulis ke log server (tidak pernah ditampilkan di UI).
 */
final class DatabaseException extends RuntimeException
{
}

/**
 * Koneksi PDO tunggal (lazy) untuk MySQL/MariaDB atau PostgreSQL.
 *
 * Driver dipilih lewat environment variable DB_DRIVER (default: mysql),
 * sehingga kode aplikasi, repository, dan test suite tetap sama untuk
 * database lokal (MySQL/MariaDB) maupun Postgres terkelola (Supabase/Neon).
 */
final class Database
{
    /** Driver yang didukung. */
    public const DRIVERS = ['mysql', 'pgsql'];

    private static ?PDO $pdo = null;

    /** @var array<string,mixed> */
    private static array $override = [];

    /**
     * Konfigurasi database yang sedang aktif (override > config/database.php).
     *
     * @return array<string,mixed>
     */
    public static function config(): array
    {
        return self::$override !== [] ? self::$override : (array) Config::get('database', []);
    }

    /**
     * Driver aktif: 'mysql' atau 'pgsql'.
     *
     * Alias postgres/postgresql diterima agar DSN dari penyedia terkelola
     * (mis. URL Postgres) bisa ditempel apa adanya.
     */
    public static function driver(): string
    {
        return self::normalizeDriver((string) (self::config()['driver'] ?? 'mysql'));
    }

    /**
     * Menormalkan nama driver (alias postgres/postgresql -> pgsql).
     */
    public static function normalizeDriver(string $driver): string
    {
        $driver = strtolower(trim($driver));

        return in_array($driver, ['pgsql', 'postgres', 'postgresql'], true) ? 'pgsql' : 'mysql';
    }

    public static function isPgsql(): bool
    {
        return self::driver() === 'pgsql';
    }

    /**
     * Mengambil koneksi PDO. Koneksi dibuat sekali per request.
     */
    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $config = self::config();
        $driver = self::driver();

        $host    = (string) ($config['host'] ?? '127.0.0.1');
        $port    = (int) ($config['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $name    = (string) ($config['name'] ?? 'cyberlab_db');
        $user    = (string) ($config['user'] ?? '');
        $pass    = (string) ($config['password'] ?? '');
        $charset = (string) ($config['charset'] ?? ($driver === 'pgsql' ? 'utf8' : 'utf8mb4'));
        $socket  = $config['socket'] ?? null;
        $sslmode = trim((string) ($config['sslmode'] ?? ''));
        $schema  = trim((string) ($config['schema'] ?? ''));

        $dsn = self::buildDsn($driver, [
            'host'    => $host,
            'port'    => $port,
            'name'    => $name,
            'charset' => $charset,
            'socket'  => $socket === null || $socket === '' ? null : (string) $socket,
            'sslmode' => $sslmode,
        ]);

        try {
            self::$pdo = new PDO($dsn, $user, $pass, self::attributes($driver));
        } catch (PDOException $e) {
            // Kredensial tidak pernah dicatat: hanya driver/host/port/nama database.
            Logger::error('Koneksi database gagal', [
                'driver'  => $driver,
                'host'    => $host,
                'port'    => $port,
                'dbname'  => $name,
                'code'    => $e->getCode(),
                'message' => $e->getMessage(),
            ]);

            throw new DatabaseException(
                'Tidak dapat terhubung ke database. Periksa konfigurasi DB_DRIVER, DB_HOST, DB_PORT, '
                . 'DB_NAME, DB_USER, dan DB_PASSWORD pada berkas .env.',
                0,
                $e
            );
        }

        // Pastikan error SQL tidak pernah bocor ke pengguna.
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Schema khusus (mis. `cyberlab` di proyek Supabase bersama) dipilih
        // setelah koneksi dibuat supaya tidak perlu meng-escape DSN.
        if ($driver === 'pgsql' && $schema !== '') {
            self::useSchema(self::$pdo, $schema);
        }

        return self::$pdo;
    }

    /**
     * Membangun DSN PDO untuk driver yang dipilih.
     *
     * @param array<string,mixed> $options
     */
    public static function buildDsn(string $driver, array $options): string
    {
        $host   = (string) ($options['host'] ?? '127.0.0.1');
        $port   = (int) ($options['port'] ?? 3306);
        $name   = (string) ($options['name'] ?? 'cyberlab_db');
        $socket = $options['socket'] ?? null;

        // Nama database kosong dipakai saat membuat database test (koneksi root).
        $dbname = $name === '' ? '' : ';dbname=' . $name;

        if ($driver === 'pgsql') {
            $dsn = sprintf('pgsql:host=%s;port=%d%s', $host, $port, $dbname);

            $sslmode = trim((string) ($options['sslmode'] ?? ''));
            if ($sslmode !== '') {
                $dsn .= ';sslmode=' . $sslmode;
            }

            return $dsn . ';connect_timeout=5';
        }

        $charset = (string) ($options['charset'] ?? 'utf8mb4');

        return $socket !== null
            ? sprintf('mysql:unix_socket=%s%s;charset=%s', (string) $socket, $dbname, $charset)
            : sprintf('mysql:host=%s;port=%d%s;charset=%s', $host, $port, $dbname, $charset);
    }

    /**
     * Atribut PDO khusus per driver (mis. EMULATE_PREPARES hanya untuk MySQL).
     *
     * @return array<int,mixed>
     */
    public static function attributes(string $driver): array
    {
        $attributes = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ];

        if ($driver !== 'pgsql') {
            // Prepared statement asli (bukan emulasi) => proteksi SQL injection
            // ditangani oleh driver, bukan oleh escaping string.
            $attributes[PDO::ATTR_EMULATE_PREPARES] = false;
            $attributes[PDO::ATTR_TIMEOUT]          = 5;
        }

        return $attributes;
    }

    /**
     * Memilih schema Postgres aktif (dipakai bila tabel tidak berada di public).
     */
    private static function useSchema(PDO $pdo, string $schema): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $schema) !== 1) {
            throw new DatabaseException('Nama DB_SCHEMA tidak valid: hanya huruf, angka, dan garis bawah.');
        }

        $pdo->exec('SET search_path TO "' . $schema . '", public');
    }

    /**
     * Menimpa konfigurasi (dipakai test suite untuk memakai database terpisah).
     *
     * @param array<string,mixed> $config
     */
    public static function override(array $config): void
    {
        self::$override = $config;
        self::$pdo      = null;
    }

    public static function reset(): void
    {
        self::$pdo      = null;
        self::$override = [];
    }

    public static function isConnected(): bool
    {
        return self::$pdo instanceof PDO;
    }

    /**
     * Menjalankan callback di dalam transaksi database.
     *
     * @template T
     * @param callable(PDO):T $callback
     * @return T
     */
    public static function transaction(callable $callback)
    {
        $pdo = self::connection();
        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }
}
