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

if (!defined('CL_TESTING')) {
    define('CL_TESTING', true);
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/TestCase.php';

/**
 * Konfigurasi database test.
 *
 * @return array<string,mixed>
 */
function test_db_config(): array
{
    return [
        'host'     => Env::get('TEST_DB_HOST', Env::get('DB_HOST', '127.0.0.1')) ?? '127.0.0.1',
        'port'     => (int) (Env::get('TEST_DB_PORT', Env::get('DB_PORT', '3306')) ?? 3306),
        'name'     => Env::get('TEST_DB_NAME', 'cyberlab_test') ?? 'cyberlab_test',
        'user'     => Env::get('TEST_DB_USER', Env::get('DB_USER', '')) ?? '',
        'password' => Env::get('TEST_DB_PASSWORD', Env::get('DB_PASSWORD', '')) ?? '',
        'charset'  => 'utf8mb4',
        'socket'   => Env::get('TEST_DB_SOCKET', Env::get('DB_SOCKET')),
    ];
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

    $dsn = $config['socket']
        ? sprintf('mysql:unix_socket=%s;charset=utf8mb4', (string) $config['socket'])
        : sprintf('mysql:host=%s;port=%d;charset=utf8mb4', (string) $config['host'], (int) $config['port']);

    $root = new PDO($dsn, (string) $config['user'], (string) $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $root->exec(sprintf(
        'CREATE DATABASE IF NOT EXISTS `%s` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
        $name
    ));

    $root->exec(sprintf('USE `%s`', $name));

    $schema = file_get_contents(CL_ROOT . '/database/schema.sql');

    if ($schema === false) {
        throw new RuntimeException('database/schema.sql tidak dapat dibaca.');
    }

    // Buang komentar baris dan pernyataan yang tidak relevan untuk database test
    // (CREATE DATABASE / USE), karena nama database ditentukan oleh test suite.
    $lines = [];

    foreach (explode("\n", $schema) as $line) {
        $trimmed = ltrim($line);

        if (str_starts_with($trimmed, '--') || $trimmed === '') {
            continue;
        }

        $lines[] = $line;
    }

    $sql = implode("\n", $lines);
    $sql = (string) preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/mi', '', $sql);
    $sql = (string) preg_replace('/^\s*USE\s+`?[A-Za-z0-9_]+`?\s*;/mi', '', $sql);

    $statements = array_filter(array_map('trim', explode(';', $sql)));

    foreach ($statements as $statement) {
        if ($statement === '') {
            continue;
        }
        $root->exec($statement);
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

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        $pdo->exec('DELETE FROM `' . $table . '`');
        $pdo->exec('ALTER TABLE `' . $table . '` AUTO_INCREMENT = 1');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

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
