<?php

declare(strict_types=1);

/**
 * Bootstrap test suite.
 *
 * - Memakai database terpisah (default: cyberlab_test) agar data aplikasi
 *   tidak tersentuh.
 * - Mengimpor database/schema.sql secara otomatis.
 * - Mengaktifkan CL_TESTING sehingga redirect()/json_response() melempar
 *   HttpException dan dapat diuji tanpa mematikan proses.
 */

use CyberLab\Auth\Auth;
use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Services\ChallengeCatalog;
use CyberLab\Services\RegistrationService;
use CyberLab\Support\Database;
use CyberLab\Support\Env;
use CyberLab\Support\PasswordPolicy;
use CyberLab\Support\SqlScript;

if (!defined('CL_TESTING')) {
    define('CL_TESTING', true);
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/TestCase.php';

/**
 * Konfigurasi database test.
 *
 * Driver mengikuti TEST_DB_DRIVER (default: DB_DRIVER, default: mysql),
 * sehingga suite yang sama bisa dijalankan di MySQL/MariaDB maupun Postgres.
 *
 * @return array<string,mixed>
 */
function test_db_config(): array
{
    $driver = strtolower(trim((string) (Env::get('TEST_DB_DRIVER', Env::get('DB_DRIVER', 'mysql')) ?? 'mysql')));
    $driver = in_array($driver, ['pgsql', 'postgres', 'postgresql'], true) ? 'pgsql' : 'mysql';

    $defaultPort = $driver === 'pgsql' ? 5432 : 3306;
    $defaultHost = $driver === 'pgsql' ? '127.0.0.1' : '127.0.0.1';

    return [
        'driver'   => $driver,
        'host'     => Env::get('TEST_DB_HOST', Env::get('DB_HOST', $defaultHost)) ?? $defaultHost,
        'port'     => (int) (Env::get('TEST_DB_PORT', Env::get('DB_PORT', (string) $defaultPort)) ?? $defaultPort),
        'name'     => Env::get('TEST_DB_NAME', 'cyberlab_test') ?? 'cyberlab_test',
        'user'     => Env::get('TEST_DB_USER', Env::get('DB_USER', '')) ?? '',
        'password' => Env::get('TEST_DB_PASSWORD', Env::get('DB_PASSWORD', '')) ?? '',
        'charset'  => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
        'socket'   => Env::get('TEST_DB_SOCKET', Env::get('DB_SOCKET')),
        'sslmode'  => Env::get('TEST_DB_SSLMODE', Env::get('DB_SSLMODE', '')) ?? '',
        // Schema test sengaja TIDAK mewarisi DB_SCHEMA produksi.
        'schema'   => Env::get('TEST_DB_SCHEMA', '') ?? '',
    ];
}

/**
 * Menjalankan seluruh pernyataan pada berkas skrip SQL.
 *
 * Memakai SqlScript::split agar blok dolar (PL/pgSQL) dan string yang memuat
 * titik koma tidak terpotong.
 */
function test_run_script(PDO $pdo, string $relativePath): void
{
    $path = CL_ROOT . '/' . ltrim($relativePath, '/');
    $sql  = @file_get_contents($path);

    if ($sql === false) {
        throw new RuntimeException($relativePath . ' tidak dapat dibaca.');
    }

    foreach (SqlScript::split($sql) as $statement) {
        $pdo->exec($statement);
    }
}

/**
 * Membuat database test + mengimpor skema (MySQL/MariaDB).
 *
 * @param array<string,mixed> $config
 */
function test_prepare_mysql(array $config, string $name): void
{
    $dsn = Database::buildDsn('mysql', array_merge($config, ['name' => '']));

    $root = new PDO($dsn, (string) $config['user'], (string) $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $root->exec(sprintf(
        'CREATE DATABASE IF NOT EXISTS `%s` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        $name
    ));

    $root->exec(sprintf('USE `%s`', $name));

    // Buang pernyataan CREATE DATABASE / USE dari schema: nama database test
    // ditentukan suite, bukan oleh berkas skema.
    $schema = (string) file_get_contents(CL_ROOT . '/database/schema.sql');
    $schema = (string) preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*$/mi', '', $schema);
    $schema = (string) preg_replace('/^\s*USE\s+`?[A-Za-z0-9_]+`?\s*;\s*$/mi', '', $schema);

    foreach (SqlScript::split($schema) as $statement) {
        $root->exec($statement);
    }
}

/**
 * Membuat database test + mengimpor skema (PostgreSQL).
 *
 * @param array<string,mixed> $config
 */
function test_prepare_pgsql(array $config, string $name): void
{
    $adminDsn = Database::buildDsn('pgsql', array_merge($config, ['name' => 'postgres']));

    $admin = new PDO($adminDsn, (string) $config['user'], (string) $config['password'], Database::attributes('pgsql'));

    $exists = $admin->prepare('SELECT 1 FROM pg_database WHERE datname = :name');
    $exists->execute([':name' => $name]);

    if ($exists->fetchColumn() === false) {
        // Nama sudah divalidasi ^[A-Za-z0-9_]+$ sehingga aman diinterpolasi.
        $admin->exec('CREATE DATABASE "' . $name . '"');
    }

    $admin = null;

    $pdo = new PDO(
        Database::buildDsn('pgsql', array_merge($config, ['name' => $name])),
        (string) $config['user'],
        (string) $config['password'],
        Database::attributes('pgsql')
    );

    // Trigger updated_at memakai fungsi yang sama; DROP TRIGGER IF EXISTS
    // membuat impor ulang tetap aman.
    test_run_script($pdo, 'database/schema.pgsql.sql');
}

/**
 * Membuat database test + mengimpor skema.
 */
function test_prepare_database(): void
{
    $config = test_db_config();
    $name   = (string) $config['name'];

    if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
        throw new RuntimeException('Nama database test tidak valid: ' . $name);
    }

    if ($config['driver'] === 'pgsql') {
        test_prepare_pgsql($config, $name);
    } else {
        test_prepare_mysql($config, $name);
    }

    Database::override($config);
}

/**
 * @return PDO
 */
function test_pdo(): PDO
{
    return Database::connection();
}

/**
 * Mengosongkan seluruh tabel (dipanggil sebelum setiap test).
 */
function test_reset(): void
{
    $pdo = test_pdo();

    $tables = [
        'activity_events',
        'local_progress_imports',
        'user_achievements',
        'challenge_submissions',
        'user_settings',
        'user_profiles',
        'user_progress',
        'login_attempts',
        'users',
    ];

    if (Database::driver() === 'pgsql') {
        // RESTART IDENTITY mengembalikan sequence ke 1 (padanan AUTO_INCREMENT = 1).
        $pdo->exec('TRUNCATE TABLE ' . implode(', ', $tables) . ', sessions RESTART IDENTITY CASCADE');
    } else {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $table) {
            $pdo->exec('DELETE FROM `' . $table . '`');
            $pdo->exec('ALTER TABLE `' . $table . '` AUTO_INCREMENT = 1');
        }
        $pdo->exec('DELETE FROM `sessions`');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    ChallengeCatalog::resetTesting();

    $_SESSION = [];
    Auth::reset();
}

/**
 * Membuat pengguna melalui RegistrationService (jalur produksi).
 *
 * @param array<string,mixed> $overrides
 * @return array{id:int, username:string, email:string, password:string, display_name:string}
 */
function test_create_user(array $overrides = []): array
{
    static $counter = 0;

    $counter++;

    $username = (string) ($overrides['username'] ?? 'operator' . $counter);
    $email    = (string) ($overrides['email'] ?? $username . '@contoh.id');
    $password = (string) ($overrides['password'] ?? 'RahasiaUji#2024!' . $counter);

    $service = new RegistrationService();
    $result  = $service->register([
        'username'         => $username,
        'email'            => $email,
        'password'         => $password,
        'password_confirm' => $password,
        'terms'            => '1',
    ], '127.0.0.1');

    if (!$result['ok']) {
        throw new RuntimeException('Gagal membuat user test: ' . json_encode($result));
    }

    return [
        'id'           => (int) $result['user_id'],
        'username'     => $username,
        'email'        => $email,
        'password'     => $password,
        'display_name' => ucfirst($username),
    ];
}

/**
 * Membuat challenge fixture untuk test (flag tidak bocor dari dataset asli).
 *
 * @param array<string,mixed> $overrides
 * @return array<string,mixed>
 */
function test_challenge(array $overrides = []): array
{
    static $counter = 0;

    $counter++;

    $flag = (string) ($overrides['flag'] ?? 'CYBERLAB{test_fixture_' . $counter . '}');

    $challenge = [
        'id'         => (string) ($overrides['id'] ?? 'test-fixture-' . $counter),
        'title'      => (string) ($overrides['title'] ?? 'Fixture Challenge ' . $counter),
        'category'   => (string) ($overrides['category'] ?? 'crypto'),
        'difficulty' => 'easy',
        'points'     => (int) ($overrides['points'] ?? 100),
        'xp'         => (int) ($overrides['xp'] ?? 120),
        'flag_hash'  => hash('sha256', $flag),
        'briefing'   => 'fixture',
        'hints'      => (array) ($overrides['hints'] ?? ['hint satu', 'hint dua']),
        'summary'    => 'fixture',
    ];

    ChallengeCatalog::addForTesting($challenge);

    return $challenge + ['flag' => $flag];
}

/**
 * Login-kan sesi untuk pengguna tertentu (meniru Auth::login + regenerate).
 *
 * @return array<string,mixed>
 */
function test_login_session(int $userId): array
{
    $pdo = test_pdo();

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if ($user === false) {
        throw new RuntimeException('User test tidak ditemukan.');
    }

    \CyberLab\Support\SessionManager::start(true);
    Auth::login($user);

    return $user;
}

/**
 * Simulasi request HTTP.
 *
 * @param array<string,mixed> $server
 */
function test_request(string $method, string $uri, array $server = []): void
{
    $_SERVER['REQUEST_METHOD'] = strtoupper($method);
    $_SERVER['REQUEST_URI']    = $uri;

    foreach ($server as $key => $value) {
        $_SERVER[$key] = $value;
    }
}

/**
 * Membuat pengguna admin langsung di database (dipakai test admin).
 */
function test_make_admin(int $userId): void
{
    test_pdo()->prepare('UPDATE users SET role = :role WHERE id = :id')
        ->execute([':role' => 'admin', ':id' => $userId]);
}

/**
 * Statistik progres pengguna dari database.
 *
 * @return array<string,mixed>
 */
function test_progress(int $userId): array
{
    $repo = new ProgressRepository(test_pdo());

    return $repo->findByUserId($userId) ?? [];
}

/**
 * Menghapus user (untuk test cascade / isolasi data).
 */
function test_delete_user(int $userId): void
{
    test_pdo()->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $userId]);
}

/**
 * Hash password untuk dipakai pada fixture langsung di database.
 */
function test_password_hash(string $password): string
{
    return PasswordPolicy::hash($password);
}

/**
 * Membaca profil pengguna.
 *
 * @return array<string,mixed>|null
 */
function test_profile(int $userId): ?array
{
    return (new ProfileRepository(test_pdo()))->findByUserId($userId);
}

/**
 * Membaca pengaturan pengguna.
 *
 * @return array<string,mixed>|null
 */
function test_settings(int $userId): ?array
{
    return (new SettingsRepository(test_pdo()))->findByUserId($userId);
}
