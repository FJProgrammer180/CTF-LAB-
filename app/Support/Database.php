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
 * Koneksi PDO tunggal (lazy) untuk MySQL/MariaDB.
 */
final class Database
{
    private static ?PDO $pdo = null;

    /** @var array<string,mixed> */
    private static array $override = [];

    /**
     * Mengambil koneksi PDO. Koneksi dibuat sekali per request.
     */
    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $config = self::$override !== [] ? self::$override : (array) Config::get('database', []);

        $host    = (string) ($config['host'] ?? '127.0.0.1');
        $port    = (int) ($config['port'] ?? 3306);
        $name    = (string) ($config['name'] ?? 'cyberlab_db');
        $user    = (string) ($config['user'] ?? '');
        $pass    = (string) ($config['password'] ?? '');
        $charset = (string) ($config['charset'] ?? 'utf8mb4');
        $socket  = $config['socket'] ?? null;

        $dsn = $socket
            ? sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $socket, $name, $charset)
            : sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Prepared statement asli (bukan emulasi) => proteksi SQL injection
                // ditangani oleh driver, bukan oleh escaping string.
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
                PDO::ATTR_TIMEOUT            => 5,
            ]);
        } catch (PDOException $e) {
            // Kredensial tidak pernah dicatat: hanya host/port/nama database.
            Logger::error('Koneksi database gagal', [
                'host'    => $host,
                'port'    => $port,
                'dbname'  => $name,
                'code'    => $e->getCode(),
                'message' => $e->getMessage(),
            ]);

            throw new DatabaseException(
                'Tidak dapat terhubung ke database. Periksa konfigurasi DB_HOST, DB_PORT, '
                . 'DB_NAME, DB_USER, dan DB_PASSWORD pada berkas .env.',
                0,
                $e
            );
        }

        // Pastikan error SQL tidak pernah bocor ke pengguna.
        self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return self::$pdo;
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
