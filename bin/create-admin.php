<?php

declare(strict_types=1);

/**
 * Bootstrap administrator pertama (CLI).
 *
 * Penggunaan:
 *   php bin/create-admin.php --create --username=rootsec --email=rootsec@contoh.id
 *   php bin/create-admin.php --promote --username=n0va
 *   php bin/create-admin.php --promote --username=n0va --force
 *
 * Aturan keamanan:
 * - Hanya dapat dijalankan dari command line (menolak SAPI web).
 * - Tidak ada password default / hard-coded: password dibaca dari prompt
 *   tersembunyi (atau stdin) dan wajib memenuhi kebijakan yang sama dengan
 *   registrasi biasa.
 * - Menolak dijalankan ulang bila sudah ada administrator aktif, kecuali
 *   benar-benar disengaja dengan --force.
 * - Semua aksi dicatat ke activity_events (tanpa menyimpan password).
 *
 * Logika utama berada di App\Services\AdminBootstrapService agar dapat diuji.
 */

use CyberLab\Services\AdminBootstrapService;
use CyberLab\Support\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("create-admin hanya dapat dijalankan dari command line.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

$options = getopt('', ['username:', 'email:', 'create', 'promote', 'force', 'password-stdin', 'help']);

if (isset($options['help'])) {
    echo <<<TXT
    CyberLab — pembuatan administrator

    Opsi:
      --create            buat akun baru dengan role admin
      --promote           naikkan akun yang sudah ada menjadi admin
      --username=<nama>   username target (wajib)
      --email=<alamat>    email untuk --create (wajib saat membuat akun baru)
      --password-stdin    baca password dari stdin (untuk otomasi/CI)
      --force             lanjutkan walau sudah ada administrator lain
      --help              tampilkan bantuan ini

    TXT;
    exit(0);
}

$username = isset($options['username']) && is_string($options['username']) ? trim($options['username']) : '';
$email    = isset($options['email']) && is_string($options['email']) ? trim($options['email']) : '';
$create   = isset($options['create']);
$promote  = isset($options['promote']);
$force    = isset($options['force']);
$pipePass = isset($options['password-stdin']);

$fail = static function (string $message, int $code = 1): void {
    fwrite(STDERR, "\n  ✗ " . $message . "\n\n");
    exit($code);
};

$say = static function (string $message): void {
    fwrite(STDOUT, '  ' . $message . "\n");
};

fwrite(STDOUT, "\n  CyberLab — setup administrator\n");
fwrite(STDOUT, '  ' . str_repeat('─', 44) . "\n");

if ($username === '') {
    $fail('Opsi --username wajib diisi.');
}

if (!$create && !$promote) {
    $fail('Pilih salah satu: --create (akun baru) atau --promote (akun yang sudah ada).');
}

try {
    $service = new AdminBootstrapService(Database::connection());
} catch (Throwable $e) {
    $fail('Tidak dapat terhubung ke database. Periksa konfigurasi .env (' . $e->getMessage() . ')');
}

$blocked = $service->assertSafeToBootstrap($force);

if ($blocked !== null) {
    $fail($blocked);
}

if ($promote) {
    $result = $service->promote($username, $force);

    if (!$result['ok']) {
        $fail($result['message']);
    }

    $say('✓ ' . $result['message']);
    $say('  Login melalui halaman /login.php lalu buka /admin/index.php.');
    exit(0);
}

// --create
if ($email === '') {
    $fail('Opsi --email wajib diisi untuk --create.');
}

/**
 * Membaca password tanpa menampilkannya di terminal.
 */
$readPassword = static function (string $label) use ($pipePass): string {
    if ($pipePass) {
        $line = fgets(STDIN);

        return trim($line === false ? '' : $line);
    }

    fwrite(STDOUT, '  ' . $label);

    $canHide = function_exists('shell_exec') && stripos(PHP_OS_FAMILY, 'Windows') === false;

    if ($canHide) {
        shell_exec('stty -echo 2>/dev/null');
    }

    $line = fgets(STDIN);

    if ($canHide) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(STDOUT, "\n");
    }

    return trim($line === false ? '' : $line);
};

$password = $readPassword('Password admin: ');
$confirm  = $readPassword('Ulangi password: ');

if ($password !== $confirm) {
    $fail('Konfirmasi password tidak cocok.');
}

$result = $service->create($username, $email, $password, $force);

if (!$result['ok']) {
    $fail($result['message']);
}

$say('✓ ' . $result['message']);
$say('  Role: admin · aktif · password tersimpan sebagai hash.');
$say('  Login melalui /login.php lalu buka /admin/index.php.');
fwrite(STDOUT, "\n");
exit(0);
