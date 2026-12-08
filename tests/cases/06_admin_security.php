<?php

declare(strict_types=1);

/**
 * Test panel admin, isolasi data, keamanan query, dan koneksi database.
 */

use CyberLab\Repositories\UserRepository;
use CyberLab\Services\AdminService;
use CyberLab\Support\Database;
use CyberLab\Support\DatabaseException;
use CyberLab\Services\LocalProgressService;
use CyberLab\Tests\TestCase as T;

return [

    'admin dapat menonaktifkan akun lain' => function (): void {
        $admin  = test_create_user();
        $target = test_create_user();
        test_make_admin((int) $admin['id']);

        $service = new AdminService();
        $result  = $service->setActive((int) $admin['id'], (int) $target['id'], false);

        T::assertTrue($result['ok'], $result['message']);
        T::assertSame(0, (int) test_pdo()->query('SELECT is_active FROM users WHERE id = ' . (int) $target['id'])->fetchColumn());
    },

    'admin tidak dapat menonaktifkan akunnya sendiri' => function (): void {
        $admin = test_create_user();
        test_make_admin((int) $admin['id']);

        $service = new AdminService();
        $result  = $service->setActive((int) $admin['id'], (int) $admin['id'], false);

        T::assertFalse($result['ok']);
        T::assertSame(1, (int) test_pdo()->query('SELECT is_active FROM users WHERE id = ' . (int) $admin['id'])->fetchColumn());
    },

    'administrator aktif terakhir tidak dapat diturunkan' => function (): void {
        $adminA = test_create_user();
        $adminB = test_create_user();
        test_make_admin((int) $adminA['id']);
        test_make_admin((int) $adminB['id']);

        // Nonaktifkan B: hanya A yang aktif sebagai admin.
        test_pdo()->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute([':id' => $adminB['id']]);

        $service = new AdminService();
        $result  = $service->setRole((int) $adminA['id'], (int) $adminB['id'], 'user');

        T::assertFalse($result['ok'], 'Admin aktif terakhir tidak boleh diturunkan');
        T::assertContains('terakhir', strtolower($result['message']));
    },

    'role tidak valid ditolak oleh service admin' => function (): void {
        $admin  = test_create_user();
        $target = test_create_user();
        test_make_admin((int) $admin['id']);

        $service = new AdminService();
        $result  = $service->setRole((int) $admin['id'], (int) $target['id'], 'superadmin');

        T::assertFalse($result['ok']);
        T::assertSame('user', test_pdo()->query('SELECT role FROM users WHERE id = ' . (int) $target['id'])->fetchColumn());
    },

    'pencarian admin aman terhadap SQL injection' => function (): void {
        test_create_user(['username' => 'aman', 'email' => 'aman@contoh.id']);

        $repo = new UserRepository(test_pdo());

        $payloads = ["' OR '1'='1", "%' OR 1=1 -- ", "aman' -- ", "' UNION SELECT * FROM users -- "];

        foreach ($payloads as $payload) {
            $result = $repo->paginate(1, 20, $payload);
            T::assertTrue($result['total'] <= 1, 'Payload tidak boleh mengembalikan seluruh tabel: ' . $payload);
        }

        // Pencarian normal tetap bekerja.
        $found = $repo->paginate(1, 20, 'aman');
        T::assertSame(1, $found['total']);
    },

    'isolasi data: dashboard hanya memuat milik pengguna yang login' => function (): void {
        $userA = test_create_user(['username' => 'alpha']);
        $userB = test_create_user(['username' => 'beta']);

        $challenge = test_challenge();
        (new \CyberLab\Services\ChallengeService())->submit(
            (int) $userA['id'],
            (string) $challenge['id'],
            (string) $challenge['flag']
        );

        $dashboardB = (new \CyberLab\Services\DashboardService())->build((int) $userB['id']);

        T::assertSame($userB['id'], (int) $dashboardB['user']['id']);
        T::assertSame(0, (int) $dashboardB['progress']['challenges_solved']);
        T::assertSame([], $dashboardB['submissions']);
        T::assertSame([], $dashboardB['achievements']['earned']);

        $dashboardA = (new \CyberLab\Services\DashboardService())->build((int) $userA['id']);
        T::assertSame(1, (int) $dashboardA['progress']['challenges_solved']);
        T::assertTrue(isset($dashboardA['submissions'][$challenge['id']]));
    },

    'impor progres localStorage memvalidasi ID dan menolak klaim ganda' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 120, 'xp' => 140]);

        $service = new LocalProgressService();

        $result = $service->import((int) $user['id'], [
            'solved'       => [$challenge['id'], 'challenge-palsu', 'lainnya-palsu'],
            // Total dari klien harus diabaikan sepenuhnya.
            'total_xp'     => 999999,
            'total_points' => 999999,
        ]);

        T::assertTrue($result['ok'], $result['message']);
        T::assertSame(1, (int) $result['data']['imported']);
        T::assertSame(2, (int) $result['data']['skipped']);
        T::assertSame(120, (int) $result['data']['awarded_points']);
        T::assertSame(140, (int) $result['data']['awarded_xp']);

        $progress = test_progress((int) $user['id']);
        T::assertSame(120, (int) $progress['total_points'], 'Total dari klien tidak boleh dipercaya');
        T::assertSame(140, (int) $progress['total_xp']);

        // Klaim kedua dengan payload sama harus ditolak.
        $again = $service->import((int) $user['id'], ['solved' => [$challenge['id']]]);
        T::assertFalse($again['ok']);
        T::assertSame('already_imported', $again['status']);

        $progressAfter = test_progress((int) $user['id']);
        T::assertSame(120, (int) $progressAfter['total_points'], 'Impor kedua tidak boleh menambah poin');
    },

    'impor progres menghormati challenge yang sudah diselesaikan' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge(['points' => 100, 'xp' => 100]);

        (new \CyberLab\Services\ChallengeService())->submit(
            (int) $user['id'],
            (string) $challenge['id'],
            (string) $challenge['flag']
        );

        $before = test_progress((int) $user['id']);

        $result = (new LocalProgressService())->import((int) $user['id'], ['solved' => [$challenge['id']]]);

        T::assertTrue($result['ok']);
        T::assertSame(0, (int) $result['data']['imported']);
        T::assertSame(1, (int) $result['data']['already_solved']);

        $after = test_progress((int) $user['id']);
        T::assertSame((int) $before['total_points'], (int) $after['total_points'], 'Hadiah tidak boleh berlipat');
    },

    'koneksi database gagal menghasilkan pesan generik tanpa kredensial' => function (): void {
        $original = test_db_config();

        try {
            Database::override([
                'host'     => '127.0.0.1',
                'port'     => 1,          // tidak ada server di port ini
                'name'     => 'cyberlab_test',
                'user'     => 'pengguna-rahasia',
                'password' => 'password-sangat-rahasia',
                'charset'  => 'utf8mb4',
                'socket'   => null,
            ]);

            $exception = T::assertThrows(DatabaseException::class, static function (): void {
                Database::connection();
            });

            $message = $exception->getMessage();

            T::assertContains('Tidak dapat terhubung ke database', $message);
            T::assertNotContains('password-sangat-rahasia', $message, 'Kredensial tidak boleh muncul pada pesan error');
            T::assertNotContains('pengguna-rahasia', $message);

            // Pesan tetap memberi petunjuk variabel environment yang harus diperiksa.
            T::assertContains('DB_HOST', $message);
        } finally {
            Database::override($original);
        }

        // Koneksi kembali normal setelah konfigurasi diperbaiki.
        T::assertGreaterThan(0, (int) Database::connection()->query('SELECT 1')->fetchColumn());
    },

    'transaksi database melakukan rollback saat terjadi exception' => function (): void {
        $pdo = test_pdo();

        try {
            Database::transaction(static function ($pdo): void {
                $pdo->prepare('INSERT INTO users (username, email, password_hash) VALUES (:u, :e, :h)')
                    ->execute([':u' => 'rollback_user', ':e' => 'rollback@contoh.id', ':h' => '$2y$10$abcdefghijklmnopqrstuv']);

                throw new RuntimeException('kegagalan yang disengaja');
            });
        } catch (Throwable $e) {
            T::assertContains('disengaja', $e->getMessage());
        }

        T::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username = 'rollback_user'")->fetchColumn());
    },

    'output HTML di-escape saat dirender' => function (): void {
        $payload = '<script>alert("xss")</script>';

        T::assertNotContains('<script>', e($payload));
        T::assertContains('&lt;script&gt;', e($payload));

        $json = e_json(['name' => '</script><img src=x onerror=alert(1)>']);
        T::assertNotContains('</script>', $json);
        T::assertContains('&lt;', $json);
    },

    'foreign key cascade menghapus data terkait saat akun dihapus' => function (): void {
        $user      = test_create_user();
        $challenge = test_challenge();

        (new \CyberLab\Services\ChallengeService())->submit(
            (int) $user['id'],
            (string) $challenge['id'],
            (string) $challenge['flag']
        );

        test_delete_user((int) $user['id']);

        foreach (['user_profiles', 'user_progress', 'user_settings', 'challenge_submissions', 'user_achievements'] as $table) {
            $count = (int) test_pdo()->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
            T::assertSame(0, $count, 'Tabel ' . $table . ' harus kosong setelah akun dihapus (ON DELETE CASCADE)');
        }
    },

];
