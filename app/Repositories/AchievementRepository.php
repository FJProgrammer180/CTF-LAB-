<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use CyberLab\Support\SqlDialect;
use PDO;

class AchievementRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function forUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT achievement_code, earned_at FROM user_achievements
             WHERE user_id = :user_id ORDER BY earned_at ASC'
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<int,string>
     */
    public function codes(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT achievement_code FROM user_achievements WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Memberikan achievement. Mengembalikan false bila sudah dimiliki
     * (unique key mencegah duplikasi).
     */
    public function grant(int $userId, string $code): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_achievements (user_id, achievement_code)
             VALUES (:user_id, :code)
             ' . SqlDialect::insertIgnore(['user_id', 'achievement_code'])
        );
        $stmt->execute([':user_id' => $userId, ':code' => $code]);

        return $stmt->rowCount() > 0;
    }

    public function count(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM user_achievements WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }
}
