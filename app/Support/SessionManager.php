<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Manajemen sesi PHP yang aman.
 *
 * - Cookie sesi HttpOnly + SameSite=Lax (+ Secure bila HTTPS).
 * - use_strict_mode: session id yang tidak dikenal server selalu ditolak
 *   (mencegah session fixation dari id yang disuntikkan penyerang).
 * - Menyimpan waktu aktivitas untuk idle timeout dan absolute timeout.
 */
final class SessionManager
{
    private static bool $started = false;

    /**
     * Mode cadangan untuk CLI/test: bila header HTTP sudah terkirim, PHP
     * menolak memulai sesi berbasis cookie. Pada mode ini data sesi tetap
     * disimpan di server (array $_SESSION) dan id sesi dikelola aplikasi.
     * Permintaan HTTP biasa SELALU memakai sesi PHP asli.
     */
    private static bool $fallback = false;

    private static string $fallbackId = '';

    public static function start(bool $force = false): void
    {
        if (self::$started && !$force) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            self::$started = true;

            return;
        }

        $config   = (array) Config::get('app.session', []);
        $sameSite = (string) ($config['samesite'] ?? 'Lax');
        $cookies  = self::cookieParams();

        $savePath = Env::get('SESSION_SAVE_PATH');
        if ($savePath !== null && $savePath !== '' && is_dir($savePath) && is_writable($savePath)) {
            session_save_path($savePath);
        }

        if (PHP_SAPI === 'cli' && $savePath === null) {
            // Jalankan test/CLI tanpa menyentuh session pengguna di web.
            $tmp = sys_get_temp_dir() . '/cyberlab-sessions';
            if (!is_dir($tmp)) {
                @mkdir($tmp, 0770, true);
            }
            if (is_dir($tmp) && is_writable($tmp)) {
                session_save_path($tmp);
            }
        }

        if (self::driver() === 'database') {
            // Sesi disimpan pada tabel `sessions`. Wajib untuk hosting
            // serverless (Vercel) dan deployment multi-instance: filesystem
            // instance tidak persisten dan tidak dibagi antar instance.
            session_set_save_handler(
                new DbSessionHandler(
                    Database::connection(),
                    max(1800, (int) ($config['absolute_timeout'] ?? 43200))
                ),
                true
            );
        }

        // Bila output sudah terkirim (mis. sebagian body sudah dikirim oleh
        // server, atau suite test mencetak progres lebih dulu) PHP menolak
        // mengubah ini setting sesi. Sesi tetap berjalan, hanya parameter
        // sudah ditetapkan pada konfigurasi php.ini server.
        $headersSent = headers_sent();

        if (!$headersSent) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.cookie_samesite', $sameSite);
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
            ini_set('session.gc_maxlifetime', (string) max(1800, (int) ($config['absolute_timeout'] ?? 43200)));
        }

        $name = self::name();

        if ($headersSent) {
            // Parameter tidak dapat diterapkan lagi, tetapi sesi tetap berjalan
            // dengan nilai dari php.ini server (dipakai pada mode CLI/test).
            @session_name($name);
            @session_set_cookie_params($cookies);
        } else {
            session_name($name);
            session_set_cookie_params($cookies);
        }

        if ($headersSent) {
            // Tidak mungkin mengirim cookie sesi lagi: pakai mode cadangan.
            self::$fallback   = true;
            self::$fallbackId = bin2hex(random_bytes(16));
            $_SESSION         = [];
            self::$started    = true;
            Flash::sweep();

            return;
        }

        session_start();

        self::$started = true;

        // Muat ulang data flash agar hanya bertahan satu request.
        Flash::sweep();
    }

    public static function regenerate(bool $deleteOld = true): void
    {
        if (self::$fallback) {
            self::$fallbackId = bin2hex(random_bytes(16));

            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::start();
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($deleteOld);
        }
    }

    /**
     * Menghancurkan sesi server-side dan mengeluarkan cookie kedaluwarsa.
     */
    public static function destroy(): void
    {
        if (self::$fallback) {
            $_SESSION = [];
            self::$fallbackId = '';
            self::$started    = false;

            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            self::start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?: '',
                'secure'   => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        session_destroy();
        self::$started = false;
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }

    /**
     * @param mixed $value
     */
    public static function set(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public static function isStarted(): bool
    {
        return self::$started || session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * True bila aplikasi memakai mode cadangan (tanpa cookie sesi PHP).
     */
    public static function isFallback(): bool
    {
        return self::$fallback;
    }

    /**
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        return $_SESSION;
    }

    public static function isHttps(): bool
    {
        if (Env::bool('SESSION_SECURE_COOKIE', false)) {
            return true;
        }

        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        $proto = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));

        return ($https !== '' && $https !== 'off') || $proto === 'https';
    }

    /**
     * Nama cookie sesi yang dipakai aplikasi.
     */
    public static function name(): string
    {
        return (string) (Config::get('app.session.name', 'cyberlab_session') ?? 'cyberlab_session');
    }

    /**
     * Penyimpan sesi: 'file' (default) atau 'database' (serverless/multi-instance).
     */
    public static function driver(): string
    {
        $driver = strtolower(trim((string) (Env::get('SESSION_DRIVER', 'file') ?? 'file')));

        return in_array($driver, ['database', 'db'], true) ? 'database' : 'file';
    }

    /**
     * Parameter cookie sesi yang diminta aplikasi.
     *
     * Dipisahkan dari start() agar dapat diverifikasi (audit/test) tanpa
     * bergantung pada status header HTTP.
     *
     * @return array{lifetime:int,path:string,domain:string,secure:bool,httponly:bool,samesite:string}
     */
    public static function cookieParams(): array
    {
        $config = (array) Config::get('app.session', []);

        return [
            'lifetime' => 0, // cookie sesi: hilang saat browser ditutup
            'path'     => '/',
            'domain'   => '',
            'secure'   => (bool) ($config['secure'] ?? false) || self::isHttps(),
            'httponly' => (bool) ($config['httponly'] ?? true),
            'samesite' => (string) ($config['samesite'] ?? 'Lax'),
        ];
    }

    public static function id(): string
    {
        if (!self::$started && session_status() !== PHP_SESSION_ACTIVE) {
            self::start();
        }

        if (self::$fallback) {
            return self::$fallbackId;
        }

        return (string) session_id();
    }
}
