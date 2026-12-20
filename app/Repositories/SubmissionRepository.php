<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use CyberLab\Support\SqlDialect;
use PDO;

/**
 * Akses data tabel `challenge_submissions`.
 *
 * Unique key (user_id, challenge_id) menjamin satu baris per pasangan,
 * sehingga status "solved" tidak mungkin tercipta dua kali.
 */
class SubmissionRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $userId, string $challengeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, challenge_id, status, attempt_count, hints_used, solved_at, created_at, updated_at
             FROM challenge_submissions WHERE user_id = :user_id AND challenge_id = :challenge_id LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Memastikan baris submission ada (idempoten).
     */
    public function ensure(int $userId, string $challengeId): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO challenge_submissions (user_id, challenge_id, status, attempt_count, hints_used)
             VALUES (:user_id, :challenge_id, :status, 0, 0)
             ' . SqlDialect::insertIgnore(['user_id', 'challenge_id'])
        );
        $stmt->execute([
            ':user_id'      => $userId,
            ':challenge_id' => $challengeId,
            ':status'       => 'in_progress',
        ]);
    }

    /**
     * Mencatat percobaan salah.
     */
    public function registerAttempt(int $userId, string $challengeId): int
    {
        $this->ensure($userId, $challengeId);

        $stmt = $this->pdo->prepare(
            'UPDATE challenge_submissions
             SET attempt_count = attempt_count + 1
             WHERE user_id = :user_id AND challenge_id = :challenge_id'
        );
        $stmt->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);

        $row = $this->find($userId, $challengeId);

        return (int) ($row['attempt_count'] ?? 0);
    }

    /**
     * Menandai challenge sebagai solved. Mengembalikan false bila sudah solved
     * sebelumnya (mencegah hadiah ganda).
     */
    public function markSolved(int $userId, string $challengeId): bool
    {
        $this->ensure($userId, $challengeId);

        $stmt = $this->pdo->prepare(
            "UPDATE challenge_submissions
             SET status = 'solved', solved_at = NOW()
             WHERE user_id = :user_id AND challenge_id = :challenge_id AND status <> 'solved'"
        );
        $stmt->execute([':user_id' => $userId, ':challenge_id' => $challengeId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @return array<int,string>
     */
    public function solvedChallengeIds(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT challenge_id FROM challenge_submissions WHERE user_id = :user_id AND status = 'solved'"
        );
        $stmt->execute([':user_id' => $userId]);

        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function countSolved(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM challenge_submissions WHERE user_id = :user_id AND status = 'solved'"
        );
        $stmt->execute([':user_id' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Aktivitas terbaru berdasarkan solved_at (bukan data fiktif).
     *
     * @return array<int,array<string,mixed>>
     */
    public function recentSolved(int $userId, int $limit = 6): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT challenge_id, attempt_count, hints_used, solved_at
             FROM challenge_submissions
             WHERE user_id = :user_id AND status = 'solved'
             ORDER BY solved_at DESC, id DESC
             LIMIT :limit"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function addHint(int $userId, string $challengeId, int $maxHints): int
    {
        $this->ensure($userId, $challengeId);

        $stmt = $this->pdo->prepare(
            'UPDATE challenge_submissions
             SET hints_used = LEAST(hints_used + 1, :max_hints)
             WHERE user_id = :user_id AND challenge_id = :challenge_id'
        );
        $stmt->bindValue(':max_hints', max(0, $maxHints), PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':challenge_id', $challengeId);
        $stmt->execute();

        $row = $this->find($userId, $challengeId);

        return (int) ($row['hints_used'] ?? 0);
    }

    /**
     * Jumlah challenge solved per kategori (kategori berasal dari dataset,
     * jadi pemetaan dilakukan di service).
     *
     * @return array<int,array<string,mixed>>
     */
    public function allForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT challenge_id, status, attempt_count, hints_used, solved_at
             FROM challenge_submissions
             WHERE user_id = :user_id
             ORDER BY updated_at DESC'
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    }
}
