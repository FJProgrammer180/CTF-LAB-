<?php

declare(strict_types=1);

namespace CyberLab\Support;

use InvalidArgumentException;

/**
 * Fragmen SQL yang berbeda antara MySQL/MariaDB dan PostgreSQL.
 *
 * Tujuannya sempit: hanya perbedaan dialek yang benar-benar dipakai aplikasi
 * (upsert idempoten, jendela waktu, pembersihan riwayat). Query lain ditulis
 * dalam SQL standar sehingga berjalan di kedua database.
 */
final class SqlDialect
{
    /**
     * True bila driver efektif adalah PostgreSQL.
     */
    public static function isPgsql(?string $driver = null): bool
    {
        return Database::normalizeDriver($driver ?? Database::driver()) === 'pgsql';
    }

    /**
     * Klausa "abaikan bila baris sudah ada" (idempoten).
     *
     * MySQL : ON DUPLICATE KEY UPDATE kolom = kolom  (self-assign = no-op)
     * Postgres: ON CONFLICT (kolom) DO NOTHING
     *
     * Keduanya menghasilkan rowCount() 0 ketika baris sudah ada, sehingga
     * pemanggil (mis. AchievementRepository::grant) tetap mendapat nilai yang
     * sama di dua database.
     *
     * @param list<string> $conflictColumns kolom unique key sebagai target konflik
     */
    public static function insertIgnore(array $conflictColumns, ?string $driver = null): string
    {
        if ($conflictColumns === []) {
            throw new InvalidArgumentException('insertIgnore membutuhkan minimal satu kolom konflik.');
        }

        if (self::isPgsql($driver)) {
            return 'ON CONFLICT (' . implode(', ', $conflictColumns) . ') DO NOTHING';
        }

        $column = $conflictColumns[0];

        return 'ON DUPLICATE KEY UPDATE ' . $column . ' = ' . $column;
    }

    /**
     * Fragmen "waktu sekarang dikurangi N detik" dengan parameter bernama.
     *
     * MySQL   : (NOW() - INTERVAL :window SECOND)
     * Postgres: (NOW() - CAST(:window AS integer) * INTERVAL '1 second')
     */
    public static function nowMinusSeconds(string $placeholder, ?string $driver = null): string
    {
        if (self::isPgsql($driver)) {
            return '(NOW() - CAST(' . $placeholder . ' AS integer) * INTERVAL \'1 second\')';
        }

        return '(NOW() - INTERVAL ' . $placeholder . ' SECOND)';
    }

    /**
     * Query sisa waktu lockout dalam detik untuk satu identifier/IP.
     *
     * Kolom di-whitelist oleh pemanggil; nilai selalu lewat parameter.
     */
    public static function lockoutRemainingQuery(string $column, ?string $driver = null): string
    {
        if (self::isPgsql($driver)) {
            return 'SELECT FLOOR(EXTRACT(EPOCH FROM (
                        MAX(attempted_at) + CAST(:lockout AS integer) * INTERVAL \'1 second\' - NOW()
                    )))
             FROM login_attempts
             WHERE action = :action
               AND successful = 0
               AND attempted_at >= ' . self::nowMinusSeconds(':window', $driver) . '
               AND ' . $column . ' = :value';
        }

        return 'SELECT TIMESTAMPDIFF(
                        SECOND,
                        NOW(),
                        MAX(attempted_at) + INTERVAL :lockout SECOND
                    )
             FROM login_attempts
             WHERE action = :action
               AND successful = 0
               AND attempted_at >= ' . self::nowMinusSeconds(':window', $driver) . '
               AND ' . $column . ' = :value';
    }

    /**
     * Query pembersihan riwayat percobaan login yang lebih tua dari 2 hari.
     */
    public static function cleanupAttemptsQuery(?string $driver = null): string
    {
        if (self::isPgsql($driver)) {
            return 'DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL \'2 days\')';
        }

        return 'DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 2 DAY)';
    }

    /**
     * Query agregat XP/poin per kategori (dipakai dashboard).
     *
     * Dibiarkan sebagai dokumentasi perbedaan: MySQL memakai IFNULL, Postgres
     * memakai COALESCE. Keduanya tersedia di MySQL 8+, sehingga COALESCE
     * dipakai untuk semua driver dan tidak perlu bercabang.
     */
    public static function emptyAsInt(string $expression): string
    {
        return 'COALESCE(' . $expression . ', 0)';
    }
}
