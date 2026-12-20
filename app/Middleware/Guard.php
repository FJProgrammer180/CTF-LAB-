<?php

declare(strict_types=1);

namespace CyberLab\Middleware;

use CyberLab\Auth\Auth;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\HttpException;
use CyberLab\Support\Logger;

/**
 * Otorisasi sisi server untuk setiap halaman / endpoint.
 *
 * Menyembunyikan tombol di frontend BUKAN otorisasi: setiap request
 * tetap melewati pemeriksaan di sini.
 */
final class Guard
{
    /**
     * Halaman hanya untuk pengguna terautentikasi.
     *
     * @return array<string,mixed> data user
     */
    public static function requireAuth(string $redirectTo = '/login.php'): array
    {
        $user = Auth::user();

        if ($user === null) {
            if (self::expectsJson()) {
                json_response([
                    'ok'      => false,
                    'code'    => 'unauthenticated',
                    'message' => 'Sesi tidak ditemukan. Silakan login kembali.',
                ], 401);
            }

            $_SESSION['_intended'] = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            Flash::error('Silakan login terlebih dahulu untuk mengakses workstation.');
            redirect($redirectTo);
        }

        return $user;
    }

    /**
     * Halaman hanya untuk tamu (belum login).
     */
    public static function requireGuest(string $redirectTo = '/'): void
    {
        if (Auth::check()) {
            redirect($redirectTo);
        }
    }

    /**
     * Halaman/endpoint hanya untuk admin — role diverifikasi dari database.
     *
     * @return array<string,mixed>
     */
    public static function requireAdmin(): array
    {
        $user = self::requireAuth();

        if (($user['role'] ?? 'user') !== 'admin') {
            Logger::warning('Akses admin ditolak', ['user_id' => $user['id'] ?? null]);

            if (self::expectsJson()) {
                json_response([
                    'ok'      => false,
                    'code'    => 'forbidden',
                    'message' => 'Akses ditolak.',
                ], 403);
            }

            if (defined('CL_TESTING') && CL_TESTING) {
                throw new HttpException(403, null, 'forbidden:admin');
            }

            // Pengguna sudah terautentikasi tetapi tidak berwenang: jawab
            // 403 Forbidden (bukan redirect, agar status otorisasi jujur).
            http_status(403);
            http_header('Content-Type: text/html; charset=UTF-8');

            require CL_APP . '/Views/errors/403.php';
            exit;
        }

        return $user;
    }

    /**
     * Semua endpoint POST wajib memiliki token CSRF yang valid.
     */
    public static function requireCsrf(): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            return;
        }

        Csrf::requireValid();
    }

    /**
     * Endpoint API hanya menerima POST.
     */
    public static function requirePost(): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_header('Allow: POST');
            json_response(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'Gunakan metode POST.'], 405);
        }
    }

    public static function expectsJson(): bool
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $xhr    = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
        $uri    = (string) ($_SERVER['REQUEST_URI'] ?? '');

        return str_contains($accept, 'application/json')
            || strtolower($xhr) === 'xmlhttprequest'
            || str_contains($uri, '/api/');
    }
}
