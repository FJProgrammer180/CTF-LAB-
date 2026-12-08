<?php

declare(strict_types=1);

namespace CyberLab\Auth;

use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Config;
use CyberLab\Support\Csrf;
use CyberLab\Support\Logger;
use CyberLab\Support\SessionManager;

/**
 * Status autentikasi berbasis sesi server-side.
 *
 * Sumber kebenaran adalah baris `users` di database: setiap request memuat
 * ulang akun dari database sehingga perubahan role / penonaktifan akun oleh
 * admin langsung berlaku (tidak bergantung pada data di cookie atau
 * localStorage milik browser).
 */
final class Auth
{
    private const KEY_USER_ID   = 'auth_user_id';
    private const KEY_STARTED   = 'auth_started_at';
    private const KEY_LAST_SEEN = 'auth_last_seen';

    /** @var array<string,mixed>|null */
    private static ?array $user = null;

    private static bool $resolved = false;

    private static ?UserRepository $users = null;

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user === null ? null : (int) $user['id'];
    }

    /**
     * @return array<string,mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }

        self::$resolved = true;

        SessionManager::start();

        $userId = $_SESSION[self::KEY_USER_ID] ?? null;

        if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
            self::$user = null;

            return null;
        }

        $userId = (int) $userId;
        $now    = time();

        $started  = (int) ($_SESSION[self::KEY_STARTED] ?? 0);
        $lastSeen = (int) ($_SESSION[self::KEY_LAST_SEEN] ?? 0);

        $idleTimeout     = (int) Config::get('app.session.idle_timeout', 7200);
        $absoluteTimeout = (int) Config::get('app.session.absolute_timeout', 43200);

        if ($started === 0 || $lastSeen === 0) {
            self::logout('invalid_session');

            return null;
        }

        if ($idleTimeout > 0 && ($now - $lastSeen) > $idleTimeout) {
            self::logout('idle_timeout');

            return null;
        }

        if ($absoluteTimeout > 0 && ($now - $started) > $absoluteTimeout) {
            self::logout('absolute_timeout');

            return null;
        }

        // Sinkronisasi ulang dengan database.
        $user = self::users()->findById($userId);

        if ($user === null || (int) $user['is_active'] !== 1) {
            self::logout('account_unavailable');

            return null;
        }

        $_SESSION[self::KEY_LAST_SEEN] = $now;

        self::$user = $user;

        return $user;
    }

    /**
     * Menandai sesi sebagai terautentikasi. Wajib dipanggil SETELAH
     * session_regenerate_id(true) untuk mencegah session fixation.
     *
     * @param array<string,mixed> $user
     */
    public static function login(array $user): void
    {
        SessionManager::start();
        SessionManager::regenerate(true);

        $_SESSION[self::KEY_USER_ID]   = (int) $user['id'];
        $_SESSION[self::KEY_STARTED]   = time();
        $_SESSION[self::KEY_LAST_SEEN] = time();

        Csrf::rotate();

        self::$user     = $user;
        self::$resolved = true;
    }

    /**
     * Menghapus status autentikasi + data sesi, lalu meregenerasi session id.
     */
    public static function logout(string $reason = 'manual'): void
    {
        SessionManager::start();

        unset(
            $_SESSION[self::KEY_USER_ID],
            $_SESSION[self::KEY_STARTED],
            $_SESSION[self::KEY_LAST_SEEN]
        );

        self::$user     = null;
        self::$resolved = true;

        // Pertahankan sesi (agar pesan flash tetap bisa ditampilkan) tetapi
        // ganti id sesi supaya id lama tidak dapat dipakai lagi.
        if (session_status() === PHP_SESSION_ACTIVE) {
            SessionManager::regenerate(true);
        }

        Csrf::rotate();

        Logger::info('Sesi autentikasi diakhiri', ['reason' => $reason]);
    }

    public static function isAdmin(): bool
    {
        $user = self::user();

        return $user !== null && ($user['role'] ?? 'user') === 'admin';
    }

    /**
     * Helper untuk test: paksa reload dari database pada pemanggilan berikutnya.
     */
    public static function reset(): void
    {
        self::$user     = null;
        self::$resolved = false;
    }

    private static function users(): UserRepository
    {
        return self::$users ??= new UserRepository();
    }
}
