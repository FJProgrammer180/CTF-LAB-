<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Config;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use CyberLab\Support\PasswordPolicy;
use CyberLab\Support\RateLimiter;
use CyberLab\Support\UsernamePolicy;
use CyberLab\Support\Validator;
use PDO;
use PDOException;

/**
 * Pendaftaran akun baru.
 *
 * Semua langkah berjalan di dalam satu transaksi: users, user_profiles,
 * user_progress, user_settings, dan activity_events dibuat bersama atau tidak
 * sama sekali.
 */
final class RegistrationService
{
    private UserRepository $users;

    private ProfileRepository $profiles;

    private ProgressRepository $progress;

    private SettingsRepository $settings;

    private ActivityRepository $activity;

    public function __construct(?PDO $pdo = null)
    {
        $pdo              = $pdo ?? Database::connection();
        $this->users      = new UserRepository($pdo);
        $this->profiles   = new ProfileRepository($pdo);
        $this->progress   = new ProgressRepository($pdo);
        $this->settings   = new SettingsRepository($pdo);
        $this->activity   = new ActivityRepository($pdo);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{ok:bool, errors:array<string,string>, message:string, user_id:?int}
     */
    public function register(array $input, string $ip): array
    {
        $username = UsernamePolicy::normalize((string) ($input['username'] ?? ''));
        $email    = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['password_confirm'] ?? '');
        $terms    = $input['terms'] ?? null;

        $maxAttempts = (int) Config::get('app.security.register_max_attempts', 8);
        $window      = (int) Config::get('app.security.register_window_seconds', 3600);

        $ipMax = (int) Config::get('app.security.register_ip_max_attempts', 20);

        if (
            RateLimiter::failures('register:' . mb_strtolower($username), $window, 'register') >= $maxAttempts
            || RateLimiter::failuresForIp($ip, $window, 'register') >= $ipMax
        ) {
            return [
                'ok'      => false,
                'errors'  => [],
                'message' => 'Terlalu banyak percobaan pendaftaran dari jaringan ini. Coba lagi nanti.',
                'user_id' => null,
            ];
        }

        $result = Validator::validate(
            [
                'username' => $username,
                'email'    => $email,
                'password' => $password,
                'password_confirm' => $confirm,
                'terms'    => $terms,
            ],
            [
                'username'         => 'required|min:3|max:24',
                'email'            => 'required|email',
                'password'         => 'required',
                'password_confirm' => 'required',
                'terms'            => 'accepted',
            ]
        );

        $errors = $result['errors'];

        if (!isset($errors['username'])) {
            $policyError = UsernamePolicy::validate($username);
            if ($policyError !== null) {
                $errors['username'] = $policyError;
            }
        }

        if (!isset($errors['password'])) {
            $policyError = PasswordPolicy::validate($password, $username, $email);
            if ($policyError !== null) {
                $errors['password'] = $policyError;
            }
        }

        if ($password !== '' && $confirm !== '' && $password !== $confirm) {
            $errors['password_confirm'] = 'Konfirmasi password tidak cocok.';
        }

        // Cek duplikat lebih dulu agar pesan lebih ramah (bukan satu-satunya
        // proteksi: unique key di database tetap menjadi penentu akhir).
        if (!isset($errors['username']) && $this->users->usernameExists($username)) {
            $errors['username'] = 'Username sudah digunakan. Pilih username lain.';
        }

        if (!isset($errors['email']) && $this->users->emailExists($email)) {
            $errors['email'] = 'Email sudah terdaftar. Gunakan email lain atau login.';
        }

        if ($errors !== []) {
            RateLimiter::record('register:' . mb_strtolower($username), $ip, false, 'register');

            return [
                'ok'      => false,
                'errors'  => $errors,
                'message' => 'Pendaftaran gagal. Periksa kembali data yang Anda masukkan.',
                'user_id' => null,
            ];
        }

        $passwordHash = PasswordPolicy::hash($password);

        try {
            $userId = Database::transaction(function (PDO $pdo) use ($username, $email, $passwordHash): int {
                $userRepo     = new UserRepository($pdo);
                $profileRepo  = new ProfileRepository($pdo);
                $progressRepo = new ProgressRepository($pdo);
                $settingsRepo = new SettingsRepository($pdo);
                $activityRepo = new ActivityRepository($pdo);

                $userId = $userRepo->create([
                    'username'      => $username,
                    'email'         => $email,
                    'password_hash' => $passwordHash,
                    'role'          => 'user', // pendaftaran biasa TIDAK pernah memberi admin
                    'is_active'     => 1,
                ]);

                $displayName = $this->defaultDisplayName($username);

                $profileRepo->create($userId, $displayName, 'neon');
                $progressRepo->createDefault($userId);
                $settingsRepo->createDefault($userId);
                $activityRepo->log($userId, 'account_created', 'Akun dibuat melalui halaman registrasi');

                return $userId;
            });
        } catch (PDOException $e) {
            Logger::error('Registrasi gagal saat menyimpan', [
                'username' => $username,
                'sqlstate' => $e->getCode(),
                'error'    => $this->sqlState($e),
            ]);

            RateLimiter::record('register:' . mb_strtolower($username), $ip, false, 'register');

            // Race condition: baris duplikat ditolak oleh unique key.
            if ($this->sqlState($e) === '23000') {
                $field = str_contains(strtolower($e->getMessage()), 'email') ? 'email' : 'username';

                return [
                    'ok'      => false,
                    'errors'  => [
                        $field => $field === 'email'
                            ? 'Email sudah terdaftar. Gunakan email lain atau login.'
                            : 'Username sudah digunakan. Pilih username lain.',
                    ],
                    'message' => 'Pendaftaran gagal karena data sudah digunakan.',
                    'user_id' => null,
                ];
            }

            return [
                'ok'      => false,
                'errors'  => [],
                'message' => 'Pendaftaran tidak dapat diselesaikan karena gangguan penyimpanan. Coba lagi.',
                'user_id' => null,
            ];
        }

        RateLimiter::record('register:' . mb_strtolower($username), $ip, true, 'register');
        Logger::info('Akun baru terdaftar', ['user_id' => $userId, 'username' => $username]);

        return [
            'ok'      => true,
            'errors'  => [],
            'message' => 'Akun berhasil dibuat. Silakan login untuk masuk ke workstation.',
            'user_id' => $userId,
        ];
    }

    private function defaultDisplayName(string $username): string
    {
        $name = trim((string) preg_replace('/[_]+/', ' ', $username));

        return $name === '' ? $username : ucwords(mb_substr($name, 0, 64));
    }

    private function sqlState(PDOException $e): string
    {
        $info = $e->errorInfo;

        if (is_array($info) && isset($info[0]) && is_string($info[0])) {
            return $info[0];
        }

        return (string) $e->getCode();
    }
}
