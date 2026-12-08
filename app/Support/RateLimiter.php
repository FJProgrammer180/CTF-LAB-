<?php

declare(strict_types=1);

namespace CyberLab\Support;

use PDO;

/**
 * Pembatas percobaan login/registrasi berbasis tabel `login_attempts`.
 *
 * Penyimpanan di server (bukan cookie) sehingga tidak dapat diakali klien.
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
     * Jumlah percobaan gagal dalam jendela waktu, untuk identifier (username/email)
     * atau alamat IP.
     */
    public static function failures(string $identifier, string $ip, int $windowSeconds, string $action = 'login'): int
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE action = :action
               AND successful = 0
               AND attempted_at >= (NOW() - INTERVAL :window SECOND)
               AND (identifier = :identifier OR ip_address = :ip)'
        );

        $stmt->bindValue(':action', $action);
        $stmt->bindValue(':window', max(1, $windowSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':identifier', mb_substr($identifier, 0, 190));
        $stmt->bindValue(':ip', mb_substr($ip, 0, 45));
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Waktu tunggu (detik) sampai percobaan berikutnya diizinkan.
     */
    public static function retryAfter(string $identifier, string $ip, int $windowSeconds, int $lockoutSeconds, string $action = 'login'): int
    {
        $pdo = Database::connection();

        // Sisa waktu dihitung sepenuhnya di sisi database agar tidak
        // terpengaruh perbedaan zona waktu PHP vs MySQL.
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
               AND (identifier = :identifier OR ip_address = :ip)'
        );

        $stmt->bindValue(':lockout', max(1, $lockoutSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':action', $action);
        $stmt->bindValue(':window', max(1, $windowSeconds), PDO::PARAM_INT);
        $stmt->bindValue(':identifier', mb_substr($identifier, 0, 190));
        $stmt->bindValue(':ip', mb_substr($ip, 0, 45));
        $stmt->execute();

        $wait = $stmt->fetchColumn();

        if ($wait === false || $wait === null) {
            return 0;
        }

        return max(0, (int) $wait);
    }

    /**
     * Menghapus catatan gagal setelah login berhasil (mencegah lockout permanen).
     */
    public static function clearFor(string $identifier, string $ip): void
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE successful = 0 AND action = :action AND (identifier = :identifier OR ip_address = :ip)'
        );
        $stmt->execute([
            ':action'     => 'login',
            ':identifier' => mb_substr($identifier, 0, 190),
            ':ip'         => mb_substr($ip, 0, 45),
        ]);
    }

    public static function isLockedOut(string $identifier, string $ip, int $maxAttempts, int $windowSeconds, int $lockoutSeconds, string $action = 'login'): bool
    {
        $failures = self::failures($identifier, $ip, $windowSeconds, $action);

        if ($failures < $maxAttempts) {
            return false;
        }

        return self::retryAfter($identifier, $ip, $windowSeconds, $lockoutSeconds, $action) > 0;
    }
}
