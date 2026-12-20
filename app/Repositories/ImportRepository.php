<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use PDO;

/**
 * Catatan migrasi progres localStorage (mencegah klaim ganda).
 */
class ImportRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $userId, string $payloadHash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, payload_hash, imported_count, skipped_count, awarded_xp, awarded_points, imported_at
             FROM local_progress_imports WHERE user_id = :user_id AND payload_hash = :hash LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId, ':hash' => $payloadHash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function record(int $userId, string $payloadHash, int $imported, int $skipped, int $xp, int $points): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO local_progress_imports
                (user_id, payload_hash, imported_count, skipped_count, awarded_xp, awarded_points)
             VALUES (:user_id, :hash, :imported, :skipped, :xp, :points)'
        );

        $stmt->execute([
            ':user_id' => $userId,
            ':hash'    => $payloadHash,
            ':imported' => max(0, $imported),
            ':skipped'  => max(0, $skipped),
            ':xp'       => max(0, $xp),
            ':points'   => max(0, $points),
        ]);
    }

    public function countForUser(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM local_progress_imports WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }
}
