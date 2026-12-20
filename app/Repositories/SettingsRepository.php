<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use CyberLab\Support\SqlDialect;
use PDO;

class SettingsRepository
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
            'SELECT user_id, theme, language, reduced_motion, created_at, updated_at
             FROM user_settings WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function createDefault(int $userId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_settings (user_id, theme, language, reduced_motion)
             VALUES (:user_id, :theme, :language, 0)
             ' . SqlDialect::insertIgnore(['user_id'])
        );
        $stmt->execute([':user_id' => $userId, ':theme' => 'dark', ':language' => 'id']);
    }

    public function update(int $userId, string $theme, string $language, bool $reducedMotion): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE user_settings
             SET theme = :theme, language = :language, reduced_motion = :reduced
             WHERE user_id = :user_id'
        );

        $stmt->execute([
            ':theme'    => $theme,
            ':language' => $language,
            ':reduced'  => $reducedMotion ? 1 : 0,
            ':user_id'  => $userId,
        ]);
    }
}
