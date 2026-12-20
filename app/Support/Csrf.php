<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Proteksi CSRF berbasis token per-sesi (synchronizer token pattern).
 *
 * Setiap form yang mengubah state wajib menyertakan token dan server
 * memverifikasinya dengan hash_equals() (timing-safe).
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';
    private const FIELD       = '_csrf';

    public static function token(): string
    {
        SessionManager::start();

        $token = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_string($token) || strlen($token) < 32) {
            $token                         = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY]   = $token;
        }

        return $token;
    }

    /**
     * Rotasi token (dipanggil setelah login/logout untuk mencegah token reuse).
     */
    public static function rotate(): void
    {
        SessionManager::start();
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
    }

    /**
     * @param mixed $token
     */
    public static function verify($token): bool
    {
        SessionManager::start();

        $expected = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_string($expected) || !is_string($token)) {
            return false;
        }

        if ($expected === '' || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    /**
     * Verifikasi token dari request POST (header X-CSRF-Token atau field _csrf).
     */
    public static function verifyRequest(): bool
    {
        $token = $_POST[self::FIELD] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

        return self::verify($token);
    }

    /**
     * Verifikasi token atau hentikan request dengan 419.
     */
    public static function requireValid(): void
    {
        if (self::verifyRequest()) {
            return;
        }

        Logger::warning('CSRF token tidak valid', [
            'path'   => $_SERVER['REQUEST_URI'] ?? '',
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        ]);

        if (wants_json() || self::isApiRequest()) {
            json_response([
                'ok'      => false,
                'code'    => 'csrf_invalid',
                'message' => 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.',
            ], 419);
        }

        http_status(419);
        Flash::error('Sesi formulir kedaluwarsa. Silakan muat ulang halaman dan coba lagi.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/login.php');
    }

    public static function isApiRequest(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');

        return str_contains($uri, '/api/');
    }
}
