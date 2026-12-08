<?php

declare(strict_types=1);

/**
 * Test login & manajemen sesi autentikasi.
 */

use CyberLab\Auth\Auth;
use CyberLab\Services\AuthenticationService;
use CyberLab\Support\SessionManager;
use CyberLab\Tests\TestCase as T;

return [

    'login berhasil dengan username dan memperbarui last_login_at' => function (): void {
        $user = test_create_user();
        SessionManager::start(true);
        $_SESSION = [];

        T::assertNull(test_pdo()->query('SELECT last_login_at FROM users WHERE id = ' . (int) $user['id'])->fetchColumn());

        $service = new AuthenticationService();
        $result  = $service->attempt($user['username'], $user['password'], '203.0.113.20');

        T::assertTrue($result['ok'], 'Login seharusnya berhasil');
        T::assertTrue(Auth::check(), 'Sesi harus terautentikasi setelah login');
        T::assertSame($user['id'], Auth::id());

        $lastLogin = test_pdo()->query('SELECT last_login_at FROM users WHERE id = ' . (int) $user['id'])->fetchColumn();
        T::assertNotNull($lastLogin, 'last_login_at harus terisi setelah login');
    },

    'login berhasil menggunakan alamat email' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();
        $result  = $service->attempt($user['email'], $user['password'], '203.0.113.21');

        T::assertTrue($result['ok']);
        T::assertSame($user['id'], Auth::id());
    },

    'password salah ditolak dengan pesan generik' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();
        $result  = $service->attempt($user['username'], 'PasswordYangSalah#1', '203.0.113.22');

        T::assertFalse($result['ok']);
        T::assertFalse(Auth::check());
        T::assertSame('Username/email atau password salah.', $result['message']);
        T::assertNotContains('password_hash', json_encode($result));
    },

    'akun tidak dikenal dan password salah memberi pesan yang sama' => function (): void {
        $service = new AuthenticationService();

        $unknown = $service->attempt('tidakada@contoh.id', 'PasswordYangSalah#1', '203.0.113.23');
        $user    = test_create_user();
        $wrong   = $service->attempt($user['username'], 'PasswordYangSalah#1', '203.0.113.23');

        T::assertSame($wrong['message'], $unknown['message'], 'Pesan tidak boleh membocorkan keberadaan akun');
        T::assertSame($wrong['ok'], $unknown['ok']);
    },

    'akun nonaktif tidak dapat login' => function (): void {
        $user = test_create_user();
        test_pdo()->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute([':id' => $user['id']]);

        $service = new AuthenticationService();
        $result  = $service->attempt($user['username'], $user['password'], '203.0.113.24');

        T::assertFalse($result['ok']);
        T::assertFalse(Auth::check());
        T::assertContains('dinonaktifkan', strtolower($result['message']));
    },

    'session id diregenerasi setelah login (anti session fixation)' => function (): void {
        $user = test_create_user();

        SessionManager::start(true);
        $_SESSION = [];

        $before = SessionManager::id();

        $service = new AuthenticationService();
        $result  = $service->attempt($user['username'], $user['password'], '203.0.113.25');

        T::assertTrue($result['ok']);

        $after = SessionManager::id();

        T::assertTrue($before !== '' && $after !== '', 'Session id harus tersedia');
        T::assertTrue($before !== $after, 'Session id harus berubah setelah login');
    },

    'login menolak percobaan berulang setelah batas throttling' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();

        for ($i = 0; $i < 5; $i++) {
            $result = $service->attempt($user['username'], 'SalahTerus#' . $i, '203.0.113.26');
            T::assertFalse($result['ok']);
        }

        $blocked = $service->attempt($user['username'], $user['password'], '203.0.113.26');

        T::assertFalse($blocked['ok'], 'Setelah 5 kegagalan, login harus diblokir sementara');
        T::assertTrue($blocked['locked'] === true, 'Status locked harus aktif');
        T::assertFalse(Auth::check());
        T::assertContains('terlalu banyak', strtolower($blocked['message']));
    },

    'throttling mengunci akun walau penyerang berganti alamat IP' => function (): void {
        $user = test_create_user();
        $service = new AuthenticationService();

        for ($i = 0; $i < 5; $i++) {
            $service->attempt($user['username'], 'SalahTerus#' . $i, '198.51.100.' . (10 + $i));
        }

        // Password benar, tetapi dari IP lain: tetap diblokir karena batas akun.
        $blocked = $service->attempt($user['username'], $user['password'], '198.51.100.99');

        T::assertFalse($blocked['ok'], 'Batas per akun harus berlaku lintas IP');
        T::assertTrue($blocked['locked'] === true);
        T::assertFalse(Auth::check());
    },

    'batas per IP tidak memblokir akun lain sebelum ambang IP tercapai' => function (): void {
        $korban = test_create_user();
        $lain   = test_create_user();
        $service = new AuthenticationService();

        // 5 kegagalan untuk akun pertama dari satu IP.
        for ($i = 0; $i < 5; $i++) {
            $service->attempt($korban['username'], 'SalahTerus#' . $i, '203.0.113.80');
        }

        // Akun lain dari IP yang sama masih dapat login (5 < 20).
        $ok = $service->attempt($lain['username'], $lain['password'], '203.0.113.80');

        T::assertTrue($ok['ok'], 'Ambang per IP belum tercapai, login harus tetap bisa');
        T::assertFalse($ok['locked'] ?? false);
    },

    'login berhasil membersihkan catatan gagal akun tersebut' => function (): void {
        $user = test_create_user();
        $service = new AuthenticationService();

        for ($i = 0; $i < 3; $i++) {
            $service->attempt($user['username'], 'SalahTerus#' . $i, '203.0.113.81');
        }

        $identifier = mb_strtolower($user['username']);
        T::assertSame(3, \CyberLab\Support\RateLimiter::failures($identifier, 900));

        $ok = $service->attempt($user['username'], $user['password'], '203.0.113.81');
        T::assertTrue($ok['ok']);

        T::assertSame(0, \CyberLab\Support\RateLimiter::failures($identifier, 900), 'Catatan gagal akun harus dibersihkan');
    },

    'SQL injection pada form login tidak menghasilkan autentikasi' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();
        $payloads = [
            "' OR '1'='1",
            "admin' --",
            "' OR 1=1 LIMIT 1 -- ",
            $user['username'] . "' OR '1'='1",
        ];

        foreach ($payloads as $payload) {
            $result = $service->attempt($payload, 'apa_saja', '203.0.113.27');
            T::assertFalse($result['ok'], 'Payload SQLi seharusnya gagal: ' . $payload);
            T::assertFalse(Auth::check());
        }

        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'logout menghapus status autentikasi dari sesi' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        T::assertTrue(Auth::check());

        Auth::logout('manual');

        T::assertFalse(Auth::check());
        T::assertNull(Auth::id());
        T::assertTrue(!isset($_SESSION['auth_user_id']), 'Kunci auth_user_id harus terhapus');
    },

    'cookie sesi dikonfigurasi HttpOnly, SameSite=Lax, tanpa localStorage' => function (): void {
        SessionManager::start(true);

        $params = SessionManager::cookieParams();

        T::assertTrue($params['httponly'], 'Cookie sesi harus HttpOnly');
        T::assertSame('Lax', $params['samesite'], 'SameSite harus Lax');
        T::assertSame('/', $params['path']);
        T::assertSame(0, $params['lifetime'], 'Harus cookie sesi (bukan persistent cookie)');
        T::assertSame('cyberlab_session', SessionManager::name());

        // Secure hanya aktif saat HTTPS.
        T::assertFalse($params['secure'], 'Tanpa HTTPS, cookie Secure tidak dipaksakan');

        // Data autentikasi disimpan di sesi server, bukan diserahkan ke klien.
        $user = test_create_user();
        test_login_session((int) $user['id']);
        T::assertSame($user['id'], $_SESSION['auth_user_id']);
        T::assertTrue(SessionManager::isStarted());
    },

    'sesi idle timeout mengakhiri autentikasi' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        T::assertTrue(Auth::check());

        // Simulasikan sesi menganggur lebih lama dari batas idle (2 jam).
        $_SESSION['auth_last_seen'] = time() - 8000;
        Auth::reset();

        T::assertFalse(Auth::check(), 'Sesi yang idle terlalu lama harus diakhiri');
        T::assertTrue(!isset($_SESSION['auth_user_id']));
    },

];
