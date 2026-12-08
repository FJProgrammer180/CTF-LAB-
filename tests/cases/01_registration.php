<?php

declare(strict_types=1);

/**
 * Test registrasi akun.
 */

use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Services\RegistrationService;
use CyberLab\Tests\TestCase as T;

return [

    'registrasi berhasil membuat baris users, profil, progres, dan settings' => function (): void {
        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'n0va',
            'email'            => 'n0va@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
            'terms'            => '1',
        ], '203.0.113.10');

        T::assertTrue($result['ok'], 'Registrasi seharusnya berhasil: ' . json_encode($result['errors']));
        T::assertNotNull($result['user_id']);

        $pdo = test_pdo();

        $user = $pdo->query('SELECT * FROM users WHERE id = ' . (int) $result['user_id'])->fetch();
        T::assertSame('n0va', $user['username']);
        T::assertSame('n0va@contoh.id', $user['email']);
        T::assertSame('user', $user['role'], 'Registrasi biasa tidak boleh memberi role admin');
        T::assertSame(1, (int) $user['is_active']);
        T::assertNull($user['last_login_at'], 'last_login_at harus kosong sebelum login pertama');

        $profile = (new ProfileRepository($pdo))->findByUserId((int) $result['user_id']);
        T::assertNotNull($profile, 'Profil harus dibuat dalam transaksi yang sama');
        T::assertSame('N0va', $profile['display_name']);

        $progress = (new ProgressRepository($pdo))->findByUserId((int) $result['user_id']);
        T::assertNotNull($progress, 'Baris user_progress harus dibuat');
        T::assertSame(0, (int) $progress['total_xp']);
        T::assertSame(0, (int) $progress['total_points']);
        T::assertSame(1, (int) $progress['current_level']);

        T::assertNotNull((new SettingsRepository($pdo))->findByUserId((int) $result['user_id']));
    },

    'duplikat username ditolak dan hanya satu baris tersimpan' => function (): void {
        test_create_user(['username' => 'operator', 'email' => 'operator@contoh.id']);

        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'operator',
            'email'            => 'lain@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
            'terms'            => '1',
        ], '203.0.113.11');

        T::assertFalse($result['ok']);
        T::assertContains('sudah digunakan', strtolower($result['errors']['username'] ?? ''));
        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'duplikat username dengan huruf besar/kecil tetap ditolak (collation CI)' => function (): void {
        test_create_user(['username' => 'Operator', 'email' => 'operator@contoh.id']);

        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'operator',
            'email'            => 'dua@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
            'terms'            => '1',
        ], '203.0.113.12');

        T::assertFalse($result['ok']);
        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'duplikat email ditolak' => function (): void {
        test_create_user(['username' => 'alpha', 'email' => 'sama@contoh.id']);

        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'beta',
            'email'            => 'sama@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
            'terms'            => '1',
        ], '203.0.113.13');

        T::assertFalse($result['ok']);
        T::assertContains('sudah terdaftar', strtolower($result['errors']['email'] ?? ''));
        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'email dengan format tidak valid ditolak' => function (): void {
        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'gamma',
            'email'            => 'bukan-email',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
            'terms'            => '1',
        ], '203.0.113.14');

        T::assertFalse($result['ok']);
        T::assertContains('email', strtolower($result['errors']['email'] ?? ''));
        T::assertSame(0, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'username yang melanggar kebijakan ditolak' => function (): void {
        $service = new RegistrationService();

        foreach (['ab', '1abc', 'admin', 'nama dengan spasi', 'double__under', 'trailing_'] as $username) {
            $result = $service->register([
                'username'         => $username,
                'email'            => 'uji@contoh.id',
                'password'         => 'RahasiaUji#2024',
                'password_confirm' => 'RahasiaUji#2024',
                'terms'            => '1',
            ], '203.0.113.15');

            T::assertFalse($result['ok'], 'Username "' . $username . '" seharusnya ditolak');
            T::assertTrue(isset($result['errors']['username']), 'Harus ada error username untuk "' . $username . '"');
        }

        T::assertSame(0, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'password lemah ditolak' => function (): void {
        $service = new RegistrationService();

        $weakPasswords = ['pendek1!', 'alllowercase', 'ALLUPPERCASE1', '1234567890', 'Password12345', 'aaaaaaaaaaaa'];

        foreach ($weakPasswords as $password) {
            $result = $service->register([
                'username'         => 'delta',
                'email'            => 'delta@contoh.id',
                'password'         => $password,
                'password_confirm' => $password,
                'terms'            => '1',
            ], '203.0.113.16');

            T::assertFalse($result['ok'], 'Password "' . $password . '" seharusnya ditolak');
            T::assertTrue(isset($result['errors']['password']));
        }
    },

    'konfirmasi password tidak cocok ditolak' => function (): void {
        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'epsilon',
            'email'            => 'epsilon@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaBaru#2025',
            'terms'            => '1',
        ], '203.0.113.17');

        T::assertFalse($result['ok']);
        T::assertContains('tidak cocok', strtolower($result['errors']['password_confirm'] ?? ''));
    },

    'syarat penggunaan wajib disetujui' => function (): void {
        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'zeta',
            'email'            => 'zeta@contoh.id',
            'password'         => 'RahasiaUji#2024',
            'password_confirm' => 'RahasiaUji#2024',
        ], '203.0.113.18');

        T::assertFalse($result['ok']);
        T::assertTrue(isset($result['errors']['terms']));
    },

    'password disimpan sebagai hash bcrypt yang dapat diverifikasi' => function (): void {
        $user = test_create_user(['password' => 'Rahasia#Sekali99']);

        $row = test_pdo()->query('SELECT password_hash FROM users WHERE id = ' . (int) $user['id'])->fetch();

        T::assertNotContains('Rahasia#Sekali99', (string) $row['password_hash'], 'Password tidak boleh disimpan plaintext');
        T::assertTrue(str_starts_with((string) $row['password_hash'], '$2y$'), 'PASSWORD_DEFAULT menghasilkan bcrypt ($2y$)');
        T::assertTrue(password_verify('Rahasia#Sekali99', (string) $row['password_hash']));
        T::assertFalse(password_verify('salah', (string) $row['password_hash']));
        T::assertGreaterThan(50, strlen((string) $row['password_hash']));
    },

    'percobaan registrasi tidak menyimpan password pada pesan error' => function (): void {
        $service = new RegistrationService();
        $result  = $service->register([
            'username'         => 'eta',
            'email'            => 'eta@contoh.id',
            'password'         => 'Lemah1',
            'password_confirm' => 'Lemah1',
            'terms'            => '1',
        ], '203.0.113.19');

        T::assertFalse($result['ok']);
        T::assertNotContains('Lemah1', json_encode($result));
    },

];
