<?php

declare(strict_types=1);

/**
 * Test jalur pembuatan admin (bin/create-admin.php) dan sinkronisasi migrasi.
 */

use CyberLab\Services\AdminBootstrapService;
use CyberLab\Support\SchemaTool;
use CyberLab\Tests\TestCase as T;

return [

    'bootstrap admin membuat akun admin lengkap dengan profil dan progres' => function (): void {
        $service = new AdminBootstrapService();
        $result  = $service->create('rootsec', 'rootsec@contoh.id', 'RootAdmin#2026!');

        T::assertTrue($result['ok'], $result['message']);
        T::assertNotNull($result['user_id']);

        $row = test_pdo()->query('SELECT role, is_active, password_hash FROM users WHERE id = ' . (int) $result['user_id'])->fetch();

        T::assertSame('admin', $row['role']);
        T::assertSame(1, (int) $row['is_active']);
        T::assertNotContains('RootAdmin#2026!', (string) $row['password_hash']);
        T::assertTrue(password_verify('RootAdmin#2026!', (string) $row['password_hash']));

        T::assertNotNull(test_profile((int) $result['user_id']));
        T::assertNotNull(test_progress((int) $result['user_id']));
        T::assertNotNull(test_settings((int) $result['user_id']));

        $logged = (int) test_pdo()
            ->query("SELECT COUNT(*) FROM activity_events WHERE event_type = 'admin_bootstrapped'")
            ->fetchColumn();
        T::assertSame(1, $logged, 'Aksi bootstrap harus tercatat di activity_events');
    },

    'bootstrap admin menolak inisialisasi ulang bila admin sudah ada' => function (): void {
        $service = new AdminBootstrapService();

        T::assertTrue($service->create('rootsec', 'rootsec@contoh.id', 'RootAdmin#2026!')['ok']);

        $second = $service->create('rootdua', 'rootdua@contoh.id', 'RootAdmin#2026!');

        T::assertFalse($second['ok'], 'Admin kedua tanpa --force harus ditolak');
        T::assertContains('administrator aktif', strtolower($second['message']));
        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'bootstrap admin dengan --force tetap menghormati kebijakan password' => function (): void {
        $service = new AdminBootstrapService();
        $service->create('rootsec', 'rootsec@contoh.id', 'RootAdmin#2026!');

        $weak = $service->create('rootdua', 'rootdua@contoh.id', 'password123', true);

        T::assertFalse($weak['ok']);
        T::assertContains('kebijakan', strtolower($weak['message']));
        T::assertSame(1, (int) test_pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());
    },

    'bootstrap promote menaikkan akun yang sudah ada' => function (): void {
        $user = test_create_user(['username' => 'calon']);

        $service = new AdminBootstrapService();
        $result  = $service->promote('calon');

        T::assertTrue($result['ok'], $result['message']);
        T::assertSame('admin', test_pdo()->query('SELECT role FROM users WHERE id = ' . (int) $user['id'])->fetchColumn());

        // Promote akun yang tidak ada gagal dengan jelas.
        T::assertFalse($service->promote('hantu')['ok']);
    },

    'bootstrap promote menolak bila sudah ada administrator aktif' => function (): void {
        test_create_user(['username' => 'calon']);
        (new AdminBootstrapService())->create('rootsec', 'rootsec@contoh.id', 'RootAdmin#2026!');

        $result = (new AdminBootstrapService())->promote('calon');

        T::assertFalse($result['ok']);
        T::assertSame('user', test_pdo()->query("SELECT role FROM users WHERE username = 'calon'")->fetchColumn());
    },

    'skrip CLI menolak eksekusi dari SAPI web' => function (): void {
        foreach (['bin/create-admin.php', 'bin/build-migration.php'] as $script) {
            $source = (string) file_get_contents(CL_ROOT . '/' . $script);

            T::assertContains("if (PHP_SAPI !== 'cli')", $source, $script . ' harus menjaga eksekusi CLI');
            T::assertContains('http_response_code(403)', $source, $script . ' harus menolak dengan 403');
        }
    },

    'migrasi tersimpan sinkron dengan schema.sql' => function (): void {
        $schema  = (string) file_get_contents(CL_ROOT . '/database/schema.sql');
        $path    = CL_ROOT . '/' . SchemaTool::MIGRATION_PATH;

        T::assertTrue(is_file($path), 'Berkas migrasi harus ada: ' . SchemaTool::MIGRATION_PATH);

        $generated = SchemaTool::migrationFromSchema($schema);
        $stored    = (string) file_get_contents($path);

        T::assertSame($generated, $stored, 'Jalankan ulang: php bin/build-migration.php');

        // Migrasi tidak boleh membuat/memilih database sendiri.
        T::assertTrue(stripos($stored, 'CREATE DATABASE') === false, 'Migrasi tidak boleh memuat CREATE DATABASE');
        T::assertTrue(stripos($stored, 'USE `cyberlab_db`') === false, 'Migrasi tidak boleh memuat USE');

        foreach (['users', 'user_profiles', 'user_progress', 'challenge_submissions', 'user_achievements', 'user_settings'] as $table) {
            T::assertContains('CREATE TABLE IF NOT EXISTS `' . $table . '`', $stored, 'Tabel ' . $table . ' harus ada pada migrasi');
        }
    },

];
