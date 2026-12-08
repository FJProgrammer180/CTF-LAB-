<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use CyberLab\Support\SqlDialect;
use PDO;

class ProgressRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, total_xp, total_points, current_level, challenges_solved, created_at, updated_at
             FROM user_progress WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Membuat baris progres awal (idempoten berkat unique key user_id).
     */
    public function createDefault(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_progress (user_id, total_xp, total_points, current_level, challenges_solved)
             VALUES (:user_id, 0, 0, 1, 0)
             ' . SqlDialect::insertIgnore(['user_id'])
        );
        $stmt->execute([':user_id' => $userId]);
    }

    /**
     * Menambah XP/poin secara atomik (tidak pernah negatif, hanya sekali panggil
     * per challenge yang berhasil).
     */
    public function addRewards(int $userId, int $xp, int $points, int $solvedDelta, int $level): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE user_progress
             SET total_xp = total_xp + :xp,
                 total_points = total_points + :points,
                 challenges_solved = challenges_solved + :solved,
                 current_level = :level
             WHERE user_id = :user_id'
        );

        $stmt->execute([
            ':xp'      => max(0, $xp),
            ':points'  => max(0, $points),
            ':solved'  => max(0, $solvedDelta),
            ':level'   => max(1, $level),
            ':user_id' => $userId,
        ]);
    }

    public function setLevel(int $userId, int $level): void
    {
        $stmt = $this->pdo->prepare('UPDATE user_progress SET current_level = :level WHERE user_id = :user_id');
        $stmt->execute([':level' => max(1, $level), ':user_id' => $userId]);
    }

    /**
     * Papan peringkat (data nyata dari database).
     *
     * @return array<int,array<string,mixed>>
     */
    public function leaderboard(int $limit = 5): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.username, p.display_name, pr.total_points, pr.total_xp, pr.current_level, pr.challenges_solved
             FROM user_progress pr
             JOIN users u ON u.id = pr.user_id
             LEFT JOIN user_profiles p ON p.user_id = u.id
             WHERE u.is_active = 1
             ORDER BY pr.total_points DESC, pr.total_xp DESC, u.id ASC
             LIMIT :limit'
        );
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Posisi pengguna pada papan peringkat.
     */
    public function rank(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) + 1
             FROM user_progress other
             JOIN users u ON u.id = other.user_id AND u.is_active = 1
             JOIN user_progress me ON me.user_id = :user_id
             WHERE other.total_points > me.total_points
                OR (other.total_points = me.total_points AND other.total_xp > me.total_xp)'
        );
        $stmt->execute([':user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }
}
