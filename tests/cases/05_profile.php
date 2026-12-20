<?php

declare(strict_types=1);

/**
 * Test pembaruan profil & perubahan password.
 */

use CyberLab\Auth\Auth;
use CyberLab\Services\AuthenticationService;
use CyberLab\Services\ProfileService;
use CyberLab\Tests\TestCase as T;

return [

    'pembaruan profil menyimpan display name, bio, avatar, dan preferensi' => function (): void {
        $user = test_create_user();

        $service = new ProfileService();
        $result  = $service->update((int) $user['id'], [
            'display_name'   => 'Nova Ardhana',
            'bio'            => 'Belajar web exploitation.',
            'avatar'         => 'violet',
            'theme'          => 'midnight',
            'language'       => 'en',
            'reduced_motion' => true,
        ]);

        T::assertTrue($result['ok'], 'Pembaruan profil harus berhasil');

        $profile = test_profile((int) $user['id']);
        T::assertSame('Nova Ardhana', $profile['display_name']);
        T::assertSame('violet', $profile['avatar']);
        T::assertSame('Belajar web exploitation.', $profile['bio']);

        $settings = test_settings((int) $user['id']);
        T::assertSame('midnight', $settings['theme']);
        T::assertSame('en', $settings['language']);
        T::assertSame(1, (int) $settings['reduced_motion']);
    },

    'display name kosong atau terlalu pendek ditolak' => function (): void {
        $user = test_create_user();

        $service = new ProfileService();

        $empty = $service->update((int) $user['id'], [
            'display_name' => '',
            'avatar' => 'neon', 'theme' => 'dark', 'language' => 'id',
        ]);

        T::assertFalse($empty['ok']);
        T::assertTrue(isset($empty['errors']['display_name']));

        $short = $service->update((int) $user['id'], [
            'display_name' => 'A',
            'avatar' => 'neon', 'theme' => 'dark', 'language' => 'id',
        ]);

        T::assertFalse($short['ok']);
    },

    'avatar atau tema di luar daftar ditolak' => function (): void {
        $user = test_create_user();

        $service = new ProfileService();

        $badAvatar = $service->update((int) $user['id'], [
            'display_name' => 'Nama Valid', 'avatar' => 'javascript:alert(1)',
            'theme' => 'dark', 'language' => 'id',
        ]);
        T::assertFalse($badAvatar['ok']);
        T::assertTrue(isset($badAvatar['errors']['avatar']));

        $badTheme = $service->update((int) $user['id'], [
            'display_name' => 'Nama Valid', 'avatar' => 'neon',
            'theme' => 'neon-glow', 'language' => 'id',
        ]);
        T::assertFalse($badTheme['ok']);
        T::assertTrue(isset($badTheme['errors']['theme']));

        // Data lama tidak berubah.
        $profile = test_profile((int) $user['id']);
        T::assertTrue($profile['display_name'] !== 'Nama Valid');
    },

    'perubahan profil pengguna lain tidak terpengaruh (isolasi)' => function (): void {
        $userA = test_create_user();
        $userB = test_create_user();

        $service = new ProfileService();
        $service->update((int) $userA['id'], [
            'display_name' => 'Pemilik A',
            'avatar' => 'ember', 'theme' => 'matrix', 'language' => 'id',
        ]);

        $profileB = test_profile((int) $userB['id']);
        T::assertTrue($profileB['display_name'] !== 'Pemilik A');
        T::assertTrue($profileB['user_id'] === $userB['id']);
    },

    'ganti password ditolak bila password saat ini salah' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();
        $result  = $service->changePassword(
            (int) $user['id'],
            'PasswordLamaYangSalah#1',
            'RahasiaKuat#2025',
            'RahasiaKuat#2025'
        );

        T::assertFalse($result['ok']);
        T::assertTrue(isset($result['errors']['current_password']));

        // Hash lama masih berlaku.
        $hash = (string) test_pdo()->query('SELECT password_hash FROM users WHERE id = ' . (int) $user['id'])->fetchColumn();
        T::assertTrue(password_verify($user['password'], $hash));
    },

    'ganti password berhasil menyimpan hash baru dan mengakhiri sesi' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        T::assertTrue(Auth::check());

        $service = new AuthenticationService();
        $result  = $service->changePassword(
            (int) $user['id'],
            $user['password'],
            'RahasiaKuat#2025',
            'RahasiaKuat#2025'
        );

        T::assertTrue($result['ok'], 'Perubahan password harus berhasil: ' . $result['message']);

        $hash = (string) test_pdo()->query('SELECT password_hash FROM users WHERE id = ' . (int) $user['id'])->fetchColumn();

        T::assertTrue(password_verify('RahasiaKuat#2025', $hash), 'Hash baru harus valid');
        T::assertFalse(password_verify($user['password'], $hash), 'Password lama tidak boleh berlaku lagi');
        T::assertFalse(Auth::check(), 'Sesi harus diakhiri setelah perubahan password');

        // Login dengan password baru berhasil, password lama gagal.
        $auth   = new AuthenticationService();
        $new    = $auth->attempt($user['username'], 'RahasiaKuat#2025', '203.0.113.40');
        T::assertTrue($new['ok']);
    },

    'password baru yang lemah atau sama dengan yang lama ditolak' => function (): void {
        $user = test_create_user();

        $service = new AuthenticationService();

        $weak = $service->changePassword((int) $user['id'], $user['password'], 'lemah123', 'lemah123');
        T::assertFalse($weak['ok']);
        T::assertTrue(isset($weak['errors']['new_password']));

        $same = $service->changePassword((int) $user['id'], $user['password'], $user['password'], $user['password']);
        T::assertFalse($same['ok']);

        $mismatch = $service->changePassword((int) $user['id'], $user['password'], 'RahasiaKuat#2025', 'PasswordLain#2025');
        T::assertFalse($mismatch['ok']);
        T::assertTrue(isset($mismatch['errors']['new_password_confirm']));
    },

    'respons profil tidak pernah memuat password hash' => function (): void {
        $user = test_create_user();
        test_login_session((int) $user['id']);

        $dashboard = (new \CyberLab\Services\DashboardService())->build((int) $user['id']);

        T::assertTrue(!isset($dashboard['user']['password_hash']), 'password_hash tidak boleh ada pada data dashboard');
        T::assertNotContains('password_hash', json_encode($dashboard));
    },

];
