<?php

declare(strict_types=1);

namespace CyberLab\Support;

use PDO;

/**
 * Pembatas percobaan login/registrasi berbasis tabel `login_attempts`.
 *
 * Penyimpanan di server (bukan cookie) sehingga tidak dapat diakali klien.
 *
 * Ada dua penghitung terpisah:
 *  - per identifier (username/email): melindungi akun dari brute force;
 *  - per alamat IP: melindungi dari penyebaran percobaan ke banyak akun.
 * Batas IP sengaja lebih longgar (default 20) supaya pengguna sah yang berbagi
 * NAT/kantor tidak saling memblokir.
 */
final class RateLimiter
{
    public static function record(string $identifier, string $ip, bool $successful, string $action = 'login'): void
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (identifier, ip_address, action, successful, attempted_at)
             VALUES (:identifier, :ip, :action, :successful, NOW())'
        );

        $stmt->execute([
            ':identifier' => mb_substr($identifier, 0, 190),
            ':ip'         => mb_substr($ip, 0, 45),
            ':action'     => $action,
            ':successful' => $successful ? 1 : 0,
        ]);

        // Bersihkan riwayat lama sesekali (murah, tidak tiap request).
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 2 DAY)');
        }
    }

    /**
     * Jumlah percobaan gagal untuk satu identifier dalam jendela waktu.
     */
    public static function failures(string $identifier, int $windowSeconds, string $action = 'login'): int
    {
        return self::countFailures('identifier', $identifier, $windowSeconds, $action);
    }

    /**
     * Jumlah percobaan gagal dari satu alamat IP dalam jendela waktu.
     */
    public static function failuresForIp(string $ip, int $windowSeconds, string $action = 'login'): int
    {
        return self::countFailures('ip_address', $ip, $windowSeconds, $action);
    }

    /**
     * Sisa detik sampai percobaan untuk identifier diizinkan lagi.
     */
    public static function retryAfter(string $identifier, int $windowSeconds, int $lockoutSeconds, string $action = 'login'): int
    {
        return self::waitFor('identifier', $identifier, $windowSeconds, $lockoutSeconds, $action);
    }

    /**
     * Sisa detik sampai percobaan dari IP diizinkan lagi.
     */
    public static function retryAfterForIp(string $ip, int $windowSeconds, int $lockoutSeconds, string $action = 'login'): int
    {
        return self::waitFor('ip_address', $ip, $windowSeconds, $lockoutSeconds, $action);
    }

    /**
     * True bila akun atau IP sudah melewati batas percobaan gagal.
     *
     * @param string $identifier username/email (sudah dinormalisasi)
     * @param string $ip         alamat klien
     * @param int    $maxAttempts batas per akun
     * @param int    $ipMaxAttempts batas per IP (lebih longgar)
     */
    public static function isLockedOut(
        string $identifier,
        string $ip,
        int $maxAttempts,
        int $windowSeconds,
        int $lockoutSeconds,
        string $action = 'login',
        int $ipMaxAttempts = 20
    ): bool {
        return self::lockoutSecondsLeft(
            $identifier,
            $ip,
            $maxAttempts,
            $windowSeconds,
            $lockoutSeconds,
            $action,
            $ipMaxAttempts
        ) > 0;
    }

    /**
     * Sisa waktu blokir (detik); 0 berarti tidak diblokir.
     */
    public static function lockoutSecondsLeft(
        string $identifier,
        string $ip,
        int $maxAttempts,
        int $windowSeconds,
        int $lockoutSeconds,
        string $action = 'login',
        int $ipMaxAttempts = 20
    ): int {
        $wait = 0;

        if (self::failures($identifier, $windowSeconds, $action) >= max(1, $maxAttempts)) {
            $wait = max($wait, self::retryAfter($identifier, $windowSeconds, $lockoutSeconds, $action));
        }

        if ($ip !== '' && self::failuresForIp($ip, $windowSeconds, $action) >= max(1, $ipMaxAttempts)) {
            $wait = max($wait, self::retryAfterForIp($ip, $windowSeconds, $lockoutSeconds, $action));
        }

        return $wait;
    }

    /**
     * Menghapus catatan gagal untuk satu identifier setelah login berhasil.
     *
     * Catatan berbasis IP sengaja dibiarkan agar keberhasilan satu akun tidak
     * mereset penghitungan percobaan gagal akun lain pada IP yang sama.
     */
    public static function clearFor(string $identifier, string $ip = ''): void
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE successful = 0 AND action = :action AND identifier = :identifier'
        );

        $stmt->execute([
            ':action'     => 'login',
            ':identifier' => mb_substr($identifier, 0, 190),
        ]);
    }

    private static function countFailures(string $column, string $value, int $windowSeconds, string $action): int
    {
        $column = $column === 'identifier' ? 'identifier' : 'ip_address';

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE action = :action
               AND successful = 0
               AND attempted_at >= (NOW() - INTERVAL :window SECOND)
               AND ' . $column . ' = :value'
        );

        $stmt->bindValue(':action', $action);
        $stmt->bindValue(':window', max(1, $windowSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':value', mb_substr($value, 0, 190));
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Sisa waktu dihitung sepenuhnya di sisi database agar tidak terpengaruh
     * perbedaan zona waktu PHP vs MySQL.
     */
    private static function waitFor(string $column, string $value, int $windowSeconds, int $lockoutSeconds, string $action): int
    {
        $column = $column === 'identifier' ? 'identifier' : 'ip_address';

        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT TIMESTAMPDIFF(
                        SECOND,
                        NOW(),
                        MAX(attempted_at) + INTERVAL :lockout SECOND
                    )
             FROM login_attempts
             WHERE action = :action
               AND successful = 0
               AND attempted_at >= (NOW() - INTERVAL :window SECOND)
               AND ' . $column . ' = :value'
        );

        $stmt->bindValue(':lockout', max(1, $lockoutSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':action', $action);
        $stmt->bindValue(':window', max(1, $windowSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':value', mb_substr($value, 0, 190));
        $stmt->execute();

        $wait = $stmt->fetchColumn();

        if ($wait === false || $wait === null) {
            return 0;
        }

        return max(0, (int) $wait);
    }
}
