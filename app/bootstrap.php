<?php

declare(strict_types=1);

/**
 * Bootstrap CyberLab V4.
 *
 * Semua entry point (public/, bin/, tests/) memuat file ini lebih dulu.
 * File ini tidak boleh menghasilkan output apa pun.
 */

use CyberLab\Support\Config;
use CyberLab\Support\Env;
use CyberLab\Support\Logger;

define('CL_ROOT', dirname(__DIR__));
define('CL_APP', __DIR__);
define('CL_START', microtime(true));

/**
 * Autoloader PSR-4 minimal: CyberLab\Foo\Bar => app/Foo/Bar.php
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'CyberLab\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $path     = CL_APP . '/' . $relative . '.php';

    if (is_file($path)) {
        require $path;
    }
});

Env::load(CL_ROOT . '/.env');
Config::boot(CL_ROOT . '/config');

require CL_APP . '/Support/helpers.php';

date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Jakarta'));

error_reporting(E_ALL);
ini_set('log_errors', '1');

if (PHP_SAPI !== 'cli') {
    // Header keamanan untuk semua respons HTML/JSON.
    send_security_headers();

    // Di produksi detail error hanya masuk log, tidak pernah ke browser.
    $debug = (bool) Config::get('app.debug', false);
    ini_set('display_errors', $debug ? '1' : '0');
    ini_set('display_startup_errors', $debug ? '1' : '0');
} else {
    ini_set('display_errors', '1');
}

/**
 * Exception handler global: log detail, tampilkan pesan generik.
 */
set_exception_handler(static function (\Throwable $e): void {
    Logger::exception($e, 'Unhandled exception');

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }

    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, '[FATAL] ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    if ((bool) Config::get('app.debug', false)) {
        echo '<pre style="white-space:pre-wrap;font:13px/1.5 monospace;padding:24px;background:#0b0f14;color:#ff6b6b">';
        echo htmlspecialchars($e::class . ': ' . $e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n\n";
        echo htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8');
        echo '</pre>';
        exit;
    }

    require CL_APP . '/Views/errors/500.php';
    exit;
});

/**
 * Error handler: promosikan warning/notice PHP menjadi exception agar
 * tidak ada bug yang tertutup diam-diam (kecuali @-suppressed).
 */
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new \ErrorException($message, 0, $severity, $file, $line);
});
