<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use PDO;

/**
 * Feed aktivitas pengguna (audit ringan).
 */
class ActivityRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    public function log(int $userId, string $eventType, ?string $detail = null): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO activity_events (user_id, event_type, detail) VALUES (:user_id, :type, :detail)'
        );

        $stmt->execute([
            ':user_id' => $userId,
            ':type'    => mb_substr($eventType, 0, 48),
            ':detail'  => $detail === null ? null : mb_substr($detail, 0, 255),
        ]);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $userId, int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT event_type, detail, created_at
             FROM activity_events
             WHERE user_id = :user_id
             ORDER BY id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function purgeOlderThanDays(int $days): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM activity_events WHERE created_at < (NOW() - INTERVAL :days DAY)');
        $stmt->bindValue(':days', max(1, $days), PDO::PARAM_INT);
        $stmt->execute();
    }
}
