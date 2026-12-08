<?php

declare(strict_types=1);

/**
 * Test otorisasi route terproteksi dan proteksi CSRF.
 */

use CyberLab\Auth\Auth;
use CyberLab\Middleware\Guard;
use CyberLab\Support\Csrf;
use CyberLab\Support\HttpException;
use CyberLab\Support\SessionManager;
use CyberLab\Tests\TestCase as T;

return [

    'pengunjung anonim diarahkan ke login pada halaman terproteksi' => function (): void {
        SessionManager::start(true);
        $_SESSION = [];
        Auth::reset();

        test_request('GET', '/index.php', ['HTTP_ACCEPT' => 'text/html']);

        $exception = T::assertThrows(HttpException::class, static function (): void {
            Guard::requireAuth();
        });

        T::assertSame(302, $exception->status, 'Harus redirect (302) ke halaman login');
        T::assertContains('/login.php', $exception->getMessage());
        T::assertSame('/index.php', $_SESSION['_intended'] ?? null, 'URL tujuan harus disimpan untuk redirect balik');
    },

    'endpoint API menolak pengunjung anonim dengan 401 JSON' => function (): void {
        SessionManager::start(true);
        $_SESSION = [];
        Auth::reset();

        test_request('POST', '/api/submit-flag.php', ['HTTP_ACCEPT' => 'application/json']);

        $exception = T::assertThrows(HttpException::class, static function (): void {
            Guard::requireAuth();
        });

        T::assertSame(401, $exception->status);
        T::assertSame('unauthenticated', $exception->payload['code'] ?? null);
    },

    'pengguna login dapat melewati guard halaman terproteksi' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        test_request('GET', '/index.php');

        $result = Guard::requireAuth();

        T::assertSame($user['id'], (int) $result['id']);
    },

    'role admin diverifikasi dari database, bukan dari sesi klien' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        test_request('GET', '/admin/index.php', ['HTTP_ACCEPT' => 'text/html']);

        // User biasa: ditolak dengan 403 Forbidden (bukan redirect).
        $denied = T::assertThrows(HttpException::class, static function (): void {
            Guard::requireAdmin();
        });
        T::assertSame(403, $denied->status);

        // Role dinaikkan langsung di database (meniru aksi admin lain).
        test_make_admin((int) $user['id']);
        Auth::reset();

        // Request berikutnya: reload dari database => diizinkan.
        $allowed = Guard::requireAdmin();
        T::assertSame('admin', $allowed['role']);

        // Role diturunkan kembali: request berikutnya ditolak lagi.
        test_pdo()->prepare("UPDATE users SET role = 'user' WHERE id = :id")->execute([':id' => $user['id']]);
        Auth::reset();

        $again = T::assertThrows(HttpException::class, static function (): void {
            Guard::requireAdmin();
        });
        T::assertSame(403, $again->status);
    },

    'akun yang dinonaktifkan langsung kehilangan akses' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        T::assertTrue(Auth::check());

        test_pdo()->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute([':id' => $user['id']]);
        Auth::reset();

        T::assertFalse(Auth::check(), 'Akun nonaktif tidak boleh memiliki sesi valid');

        test_request('GET', '/index.php');
        $exception = T::assertThrows(HttpException::class, static function (): void {
            Guard::requireAuth();
        });
        T::assertSame(302, $exception->status);
    },

    'CSRF: token valid diterima' => function (): void {
        SessionManager::start(true);
        $_SESSION = [];

        $token = Csrf::token();
        T::assertSame(64, strlen($token), 'Token CSRF harus 32 byte hex');

        $_POST['_csrf'] = $token;
        T::assertTrue(Csrf::verifyRequest());

        $_POST = [];
    },

    'CSRF: token kosong atau salah ditolak dengan 419' => function (): void {
        SessionManager::start(true);
        $_SESSION = [];
        $token = Csrf::token();

        $_POST = [];

        $missing = T::assertThrows(HttpException::class, static function (): void {
            test_request('POST', '/api/submit-flag.php', ['HTTP_ACCEPT' => 'application/json']);
            Csrf::requireValid();
        });
        T::assertSame(419, $missing->status);

        $_POST['_csrf'] = 'token-palsu-yang-tidak-pernah-dibuat';

        $wrong = T::assertThrows(HttpException::class, static function (): void {
            Csrf::requireValid();
        });
        T::assertSame(419, $wrong->status);

        // Token milik sesi lain juga tidak boleh diterima.
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $_POST['_csrf'] = $token;

        $rotated = T::assertThrows(HttpException::class, static function (): void {
            Csrf::requireValid();
        });
        T::assertSame(419, $rotated->status);

        $_POST = [];
    },

    'CSRF: token dirotasi setelah login dan logout' => function (): void {
        $user = test_create_user();

        SessionManager::start(true);
        $_SESSION = [];

        $before = Csrf::token();

        $service = new \CyberLab\Services\AuthenticationService();
        $service->attempt($user['username'], $user['password'], '203.0.113.30');

        $afterLogin = Csrf::token();
        T::assertTrue($before !== $afterLogin, 'Token CSRF harus berubah setelah login');

        Auth::logout('manual');

        $afterLogout = Csrf::token();
        T::assertTrue($afterLogin !== $afterLogout, 'Token CSRF harus berubah setelah logout');
    },

    'endpoint API menolak metode selain POST' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        test_request('GET', '/api/submit-flag.php', ['HTTP_ACCEPT' => 'application/json']);

        $exception = T::assertThrows(HttpException::class, static function (): void {
            Guard::requirePost();
        });

        T::assertSame(405, $exception->status);
    },

];
