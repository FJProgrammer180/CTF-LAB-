<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use PDO;
use PDOException;

/**
 * Operasi panel admin.
 *
 * Setiap aksi memerlukan role admin yang diverifikasi dari database oleh
 * Guard::requireAdmin(). Service ini menambahkan pengamanan tambahan:
 * - admin tidak dapat menonaktifkan akunnya sendiri;
 * - admin terakhir yang aktif tidak dapat diturunkan/dinonaktifkan.
 */
final class AdminService
{
    private PDO $pdo;

    private UserRepository $users;

    private ProgressRepository $progress;

    private SubmissionRepository $submissions;

    private ActivityRepository $activity;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo         = $pdo ?? Database::connection();
        $this->users       = new UserRepository($this->pdo);
        $this->progress    = new ProgressRepository($this->pdo);
        $this->submissions = new SubmissionRepository($this->pdo);
        $this->activity    = new ActivityRepository($this->pdo);
    }

    /**
     * @return array<string,mixed>
     */
    public function overview(): array
    {
        $totalUsers = $this->users->countAll();

        $activeUsers = (int) $this->pdo
            ->query('SELECT COUNT(*) FROM users WHERE is_active = 1')
            ->fetchColumn();

        $admins = $this->users->countAdmins();

        $totalXp = (int) $this->pdo->query('SELECT COALESCE(SUM(total_xp),0) FROM user_progress')->fetchColumn();
        $totalPoints = (int) $this->pdo->query('SELECT COALESCE(SUM(total_points),0) FROM user_progress')->fetchColumn();
        $totalSolved = (int) $this->pdo->query("SELECT COUNT(*) FROM challenge_submissions WHERE status = 'solved'")->fetchColumn();

        $recentUsers = $this->pdo
            ->query('SELECT id, username, email, role, is_active, created_at FROM users ORDER BY id DESC LIMIT 8')
            ->fetchAll();

        $recentSolves = $this->pdo
            ->query("SELECT s.challenge_id, s.solved_at, u.username
                     FROM challenge_submissions s
                     JOIN users u ON u.id = s.user_id
                     WHERE s.status = 'solved'
                     ORDER BY s.solved_at DESC LIMIT 8")
            ->fetchAll();

        return [
            'total_users'    => $totalUsers,
            'active_users'   => $activeUsers,
            'admins'         => $admins,
            'total_xp'       => $totalXp,
            'total_points'   => $totalPoints,
            'total_solved'   => $totalSolved,
            'catalog_total'  => ChallengeCatalog::totalCount(),
            'recent_users'   => $recentUsers,
            'recent_solves'  => $recentSolves,
        ];
    }

    /**
     * @return array{ok:bool, message:string}
     */
    public function setActive(int $actorId, int $targetId, bool $active): array
    {
        if ($actorId === $targetId) {
            return ['ok' => false, 'message' => 'Anda tidak dapat menonaktifkan akun sendiri.'];
        }

        $target = $this->users->findById($targetId);

        if ($target === null) {
            return ['ok' => false, 'message' => 'Akun tidak ditemukan.'];
        }

        if (!$active && $target['role'] === 'admin' && $this->users->countAdmins() <= 1) {
            return ['ok' => false, 'message' => 'Tidak dapat menonaktifkan administrator aktif terakhir.'];
        }

        try {
            $this->users->setActive($targetId, $active);
            $this->activity->log($actorId, 'admin_user_status', sprintf(
                'Akun %s %s',
                $target['username'],
                $active ? 'diaktifkan' : 'dinonaktifkan'
            ));
        } catch (PDOException $e) {
            Logger::exception($e, 'Admin gagal mengubah status akun');

            return ['ok' => false, 'message' => 'Perubahan status gagal disimpan.'];
        }

        return [
            'ok'      => true,
            'message' => sprintf('Akun %s berhasil %s.', $target['username'], $active ? 'diaktifkan' : 'dinonaktifkan'),
        ];
    }

    /**
     * @return array{ok:bool, message:string}
     */
    public function setRole(int $actorId, int $targetId, string $role): array
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            return ['ok' => false, 'message' => 'Role tidak valid.'];
        }

        $target = $this->users->findById($targetId);

        if ($target === null) {
            return ['ok' => false, 'message' => 'Akun tidak ditemukan.'];
        }

        if ($actorId === $targetId) {
            return ['ok' => false, 'message' => 'Anda tidak dapat mengubah role akun sendiri.'];
        }

        if ($role === 'user' && $target['role'] === 'admin' && $this->users->countAdmins() <= 1) {
            return ['ok' => false, 'message' => 'Tidak dapat menurunkan administrator aktif terakhir.'];
        }

        try {
            $this->users->setRole($targetId, $role);
            $this->activity->log($actorId, 'admin_role_change', sprintf(
                'Role %s diubah menjadi %s',
                $target['username'],
                $role
            ));
        } catch (PDOException $e) {
            Logger::exception($e, 'Admin gagal mengubah role');

            return ['ok' => false, 'message' => 'Perubahan role gagal disimpan.'];
        }

        return ['ok' => true, 'message' => sprintf('Role %s sekarang %s.', $target['username'], $role)];
    }

    /**
     * @return array<string,mixed>
     */
    public function userDetail(int $userId): array
    {
        $user = $this->users->findById($userId);

        if ($user === null) {
            throw new \RuntimeException('Akun tidak ditemukan.');
        }

        unset($user['password_hash']);

        return [
            'user'        => $user,
            'progress'    => $this->progress->findByUserId($userId),
            'solved'      => $this->submissions->countSolved($userId),
            'submissions' => $this->submissions->allForUser($userId),
        ];
    }
}
