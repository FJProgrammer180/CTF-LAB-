<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use PDO;

class ProfileRepository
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
            'SELECT user_id, display_name, avatar, bio, created_at, updated_at
             FROM user_profiles WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function create(int $userId, string $displayName, string $avatar = 'neon', ?string $bio = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_profiles (user_id, display_name, avatar, bio)
             VALUES (:user_id, :display_name, :avatar, :bio)'
        );

        $stmt->execute([
            ':user_id'      => $userId,
            ':display_name' => $displayName,
            ':avatar'       => $avatar,
            ':bio'          => $bio,
        ]);
    }

    public function update(int $userId, string $displayName, string $avatar, ?string $bio): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE user_profiles
             SET display_name = :display_name, avatar = :avatar, bio = :bio
             WHERE user_id = :user_id'
        );

        $stmt->execute([
            ':display_name' => $displayName,
            ':avatar'       => $avatar,
            ':bio'          => $bio,
            ':user_id'      => $userId,
        ]);
    }
}
