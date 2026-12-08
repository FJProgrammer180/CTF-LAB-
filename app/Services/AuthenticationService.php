<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Auth\Auth;
use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Config;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use CyberLab\Support\PasswordPolicy;
use CyberLab\Support\RateLimiter;
use CyberLab\Support\Validator;
use PDOException;

/**
 * Autentikasi berbasis database.
 *
 * Tidak ada jalur login "demo": keberhasilan hanya bila password_verify()
 * cocok dengan hash di tabel users dan akun dalam status aktif.
 */
final class AuthenticationService
{
    private UserRepository $users;

    private ActivityRepository $activity;

    public function __construct(?\PDO $pdo = null)
    {
        $pdo            = $pdo ?? Database::connection();
        $this->users    = new UserRepository($pdo);
        $this->activity = new ActivityRepository($pdo);
    }

    /**
     * @return array{ok:bool, message:string, errors:array<string,string>, locked:bool}
     */
    public function attempt(string $login, string $password, string $ip): array
    {
        $login    = trim($login);
        $password = (string) $password;

        $result = Validator::validate(
            ['login' => $login, 'password' => $password],
            ['login' => 'required|max:190', 'password' => 'required|max:128']
        );

        if (!$result['valid']) {
            $errors = $result['errors'];

            return [
                'ok'      => false,
                'message' => $errors['login'] ?? ($errors['password'] ?? 'Kredensial tidak valid.'),
                'errors'  => $errors,
                'locked'  => false,
            ];
        }

        $maxAttempts = (int) Config::get('app.security.login_max_attempts', 5);
        $ipMax       = (int) Config::get('app.security.login_ip_max_attempts', 20);
        $window      = (int) Config::get('app.security.login_window_seconds', 900);
        $lockout     = (int) Config::get('app.security.login_lockout_seconds', 900);
        $identifier  = mb_strtolower($login);

        if (RateLimiter::isLockedOut($identifier, $ip, $maxAttempts, $window, $lockout, 'login', $ipMax)) {
            $retry = RateLimiter::lockoutSecondsLeft($identifier, $ip, $maxAttempts, $window, $lockout, 'login', $ipMax);

            Logger::warning('Login diblokir sementara (throttling)', ['identifier' => $identifier, 'ip' => $ip]);

            return [
                'ok'      => false,
                'message' => sprintf(
                    'Terlalu banyak percobaan login. Coba lagi dalam %d menit.',
                    max(1, (int) ceil($retry / 60))
                ),
                'errors'  => [],
                'locked'  => true,
            ];
        }

        $user = $this->users->findByLogin($login);

        // Selalu jalankan password_verify (juga saat user tidak ada) agar waktu
        // respons tidak membocorkan keberadaan akun.
        $hash   = is_array($user) ? (string) $user['password_hash'] : self::dummyHash();
        $valid  = PasswordPolicy::verify($password, $hash);

        if (!is_array($user) || !$valid) {
            RateLimiter::record($identifier, $ip, false, 'login');

            return [
                'ok'      => false,
                'message' => 'Username/email atau password salah.',
                'errors'  => [],
                'locked'  => false,
            ];
        }

        if ((int) $user['is_active'] !== 1) {
            RateLimiter::record($identifier, $ip, false, 'login');
            Logger::warning('Login ditolak: akun nonaktif', ['user_id' => $user['id']]);

            return [
                'ok'      => false,
                'message' => 'Akun ini sedang dinonaktifkan. Hubungi administrator.',
                'errors'  => [],
                'locked'  => false,
            ];
        }

        // Upgrade hash bila algoritma default PHP berubah.
        if (PasswordPolicy::needsRehash((string) $user['password_hash'])) {
            try {
                $this->users->updatePasswordHash((int) $user['id'], PasswordPolicy::hash($password));
            } catch (PDOException $e) {
                Logger::exception($e, 'Gagal rehash password');
            }
        }

        try {
            $this->users->touchLastLogin((int) $user['id']);
            $this->activity->log((int) $user['id'], 'login_success', 'Login melalui form');
        } catch (PDOException $e) {
            Logger::exception($e, 'Gagal memperbarui last_login_at');
        }

        // Session ID baru setelah autentikasi (mencegah session fixation).
        Auth::login($user);

        RateLimiter::clearFor($identifier, $ip);
        RateLimiter::record($identifier, $ip, true, 'login');

        // Muat ulang dari database supaya last_login_at pada sesi sudah terbaru.
        $fresh = $this->users->findById((int) $user['id']);
        if (is_array($fresh)) {
            Auth::reset();
        }

        Logger::info('Login berhasil', ['user_id' => $user['id']]);

        return [
            'ok'      => true,
            'message' => 'Login berhasil.',
            'errors'  => [],
            'locked'  => false,
        ];
    }

    /**
     * Ganti password setelah memverifikasi password saat ini.
     *
     * @return array{ok:bool, errors:array<string,string>, message:string}
     */
    public function changePassword(int $userId, string $current, string $new, string $confirm): array
    {
        $user = $this->users->findById($userId);

        if ($user === null) {
            return ['ok' => false, 'errors' => [], 'message' => 'Akun tidak ditemukan.'];
        }

        if ($current === '') {
            return ['ok' => false, 'errors' => ['current_password' => 'Password saat ini wajib diisi.'], 'message' => 'Periksa kembali input Anda.'];
        }

        if (!PasswordPolicy::verify($current, (string) $user['password_hash'])) {
            Logger::warning('Perubahan password ditolak: password lama salah', ['user_id' => $userId]);

            return [
                'ok'      => false,
                'errors'  => ['current_password' => 'Password saat ini salah.'],
                'message' => 'Password saat ini tidak cocok.',
            ];
        }

        if ($new !== $confirm) {
            return [
                'ok'      => false,
                'errors'  => ['new_password_confirm' => 'Konfirmasi password baru tidak cocok.'],
                'message' => 'Konfirmasi password baru tidak cocok.',
            ];
        }

        $policyError = PasswordPolicy::validate($new, (string) $user['username'], (string) $user['email']);

        if ($policyError !== null) {
            return ['ok' => false, 'errors' => ['new_password' => $policyError], 'message' => $policyError];
        }

        if (PasswordPolicy::verify($new, (string) $user['password_hash'])) {
            return [
                'ok'      => false,
                'errors'  => ['new_password' => 'Password baru harus berbeda dari password saat ini.'],
                'message' => 'Password baru harus berbeda dari password saat ini.',
            ];
        }

        try {
            $this->users->updatePasswordHash($userId, PasswordPolicy::hash($new));
            Auth::reset();
            Auth::logout('password_changed');
            $this->activity->log($userId, 'password_changed', 'Password diperbarui dari halaman profil');
        } catch (PDOException $e) {
            Logger::exception($e, 'Gagal mengubah password');

            return [
                'ok'      => false,
                'errors'  => [],
                'message' => 'Password tidak dapat diubah karena gangguan penyimpanan. Coba lagi.',
            ];
        }

        return ['ok' => true, 'errors' => [], 'message' => 'Password berhasil diperbarui. Silakan login kembali.'];
    }

    public function clientIp(): string
    {
        foreach (['REMOTE_ADDR'] as $key) {
            $value = $_SERVER[$key] ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return '0.0.0.0';
    }

    private static function dummyHash(): string
    {
        // Hash bcrypt valid dari string acak; hanya untuk menyamakan waktu.
        static $hash = null;

        if ($hash === null) {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        }

        return (string) $hash;
    }
}
