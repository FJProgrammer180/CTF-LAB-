<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Database;
use CyberLab\Support\PasswordPolicy;
use CyberLab\Support\UsernamePolicy;
use PDO;

/**
 * Pembuatan administrator pertama.
 *
 * Logika dipisah dari bin/create-admin.php supaya:
 *  - skrip CLI tetap tipis (argumen + prompt password),
 *  - alur penting (validasi, transaksi, penolakan inisialisasi ulang)
 *    dapat diuji otomatis.
 *
 * Tidak ada password default. Pembuatan admin HANYA lewat jalur ini,
 * tidak pernah lewat registrasi web.
 */
final class AdminBootstrapService
{
    private PDO $pdo;

    private UserRepository $users;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo   = $pdo ?? Database::connection();
        $this->users = new UserRepository($this->pdo);
    }

    public function activeAdminCount(): int
    {
        return $this->users->countAdmins();
    }

    /**
     * Menolak inisialisasi ulang bila sudah ada administrator aktif.
     */
    public function assertSafeToBootstrap(bool $force = false): ?string
    {
        $admins = $this->activeAdminCount();

        if ($admins > 0 && !$force) {
            return sprintf(
                'Sudah ada %d administrator aktif. Inisialisasi ulang ditolak untuk mencegah '
                . 'penyalahgunaan. Gunakan panel admin, atau tambahkan --force jika benar-benar disengaja.',
                $admins
            );
        }

        return null;
    }

    /**
     * Membuat akun administrator baru beserta profil, progres, settings,
     * dan catatan audit dalam satu transaksi.
     *
     * @return array{ok:bool, message:string, user_id:int|null}
     */
    public function create(string $username, string $email, string $password, bool $force = false): array
    {
        $username = trim($username);
        $email    = mb_strtolower(trim($email));

        $blocked = $this->assertSafeToBootstrap($force);

        if ($blocked !== null) {
            return ['ok' => false, 'message' => $blocked, 'user_id' => null];
        }

        $usernameError = UsernamePolicy::validate($username);

        if ($usernameError !== null) {
            return ['ok' => false, 'message' => 'Username tidak valid: ' . $usernameError, 'user_id' => null];
        }

        if ($this->users->usernameExists($username)) {
            return ['ok' => false, 'message' => 'Username sudah digunakan.', 'user_id' => null];
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'message' => 'Alamat email tidak valid.', 'user_id' => null];
        }

        if ($this->users->emailExists($email)) {
            return ['ok' => false, 'message' => 'Email sudah terdaftar.', 'user_id' => null];
        }

        $passwordError = PasswordPolicy::validate($password, $username, $email);

        if ($passwordError !== null) {
            return ['ok' => false, 'message' => 'Password tidak memenuhi kebijakan: ' . $passwordError, 'user_id' => null];
        }

        $hash = PasswordPolicy::hash($password);

        try {
            $userId = Database::transaction(function (PDO $pdo) use ($username, $email, $hash): int {
                $userId = (new UserRepository($pdo))->create([
                    'username'      => $username,
                    'email'         => $email,
                    'password_hash' => $hash,
                    'role'          => 'admin',
                    'is_active'     => 1,
                ]);

                (new ProfileRepository($pdo))->create($userId, ucfirst($username), 'violet');
                (new ProgressRepository($pdo))->createDefault($userId);
                (new SettingsRepository($pdo))->createDefault($userId);
                (new ActivityRepository($pdo))->log(
                    $userId,
                    'admin_bootstrapped',
                    'Akun admin dibuat melalui bin/create-admin.php'
                );

                return $userId;
            });
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal membuat akun admin: ' . $e->getMessage(), 'user_id' => null];
        }

        return [
            'ok'      => true,
            'message' => 'Akun administrator dibuat (id ' . $userId . ').',
            'user_id' => $userId,
        ];
    }

    /**
     * Menaikkan role akun yang sudah ada menjadi admin.
     *
     * @return array{ok:bool, message:string, user_id:int|null}
     */
    public function promote(string $username, bool $force = false): array
    {
        $username = trim($username);

        $blocked = $this->assertSafeToBootstrap($force);

        if ($blocked !== null) {
            return ['ok' => false, 'message' => $blocked, 'user_id' => null];
        }

        $user = $this->users->findByUsername($username);

        if ($user === null) {
            return ['ok' => false, 'message' => 'Akun "' . $username . '" tidak ditemukan.', 'user_id' => null];
        }

        if ($user['role'] === 'admin') {
            return ['ok' => true, 'message' => 'Akun "' . $username . '" sudah memiliki role admin.', 'user_id' => (int) $user['id']];
        }

        $this->users->setRole((int) $user['id'], 'admin');

        (new ActivityRepository($this->pdo))->log(
            (int) $user['id'],
            'admin_bootstrapped',
            'Role dinaikkan melalui bin/create-admin.php'
        );

        return [
            'ok'      => true,
            'message' => 'Akun "' . $username . '" sekarang memiliki role admin.',
            'user_id' => (int) $user['id'],
        ];
    }
}
