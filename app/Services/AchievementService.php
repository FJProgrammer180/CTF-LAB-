<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\AchievementRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Support\Database;
use PDO;

/**
 * Evaluasi achievement sepenuhnya dari data database.
 *
 * Dipanggil di dalam transaksi submit challenge sehingga achievement
 * yang diberikan konsisten dengan reward poin/XP.
 */
final class AchievementService
{
    /**
     * @return array<int,string> kode achievement yang baru diberikan
     */
    public function evaluate(int $userId, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Database::connection();

        $submissions = new SubmissionRepository($pdo);
        $achievements = new AchievementRepository($pdo);
        $progressRepo = new ProgressRepository($pdo);

        $solvedIds      = $submissions->solvedChallengeIds($userId);
        $solvedCount    = count($solvedIds);
        $progress       = $progressRepo->findByUserId($userId) ?? ['total_xp' => 0, 'current_level' => 1];
        $catalogTotal   = ChallengeCatalog::totalCount();

        $perCategory = [];
        $noHintCount = 0;

        foreach ($submissions->allForUser($userId) as $row) {
            if (($row['status'] ?? '') !== 'solved') {
                continue;
            }

            $challenge = ChallengeCatalog::find((string) $row['challenge_id']);
            if ($challenge !== null) {
                $category = (string) $challenge['category'];
                $perCategory[$category] = ($perCategory[$category] ?? 0) + 1;
            }

            if ((int) ($row['hints_used'] ?? 0) === 0) {
                $noHintCount++;
            }
        }

        $level = LevelService::levelForXp((int) ($progress['total_xp'] ?? 0));

        $rules = [
            'first_blood'      => $solvedCount >= 1,
            'triage'           => $solvedCount >= 3,
            'specialist'       => $solvedCount >= 6,
            'shadow_runner'    => $solvedCount >= 10,
            'completionist'    => $catalogTotal > 0 && $solvedCount >= $catalogTotal,
            'crypto_initiate'  => ($perCategory['crypto'] ?? 0) >= 2,
            'web_breaker'      => ($perCategory['web'] ?? 0) >= 2,
            'forensic_eye'     => ($perCategory['forensics'] ?? 0) >= 2,
            'reverse_engineer' => ($perCategory['reversing'] ?? 0) >= 1,
            'purist'           => $noHintCount >= 3,
            'level_five'       => $level >= 5,
        ];

        $granted = [];

        foreach ($rules as $code => $passed) {
            if ($passed && $achievements->grant($userId, $code)) {
                $granted[] = $code;
            }
        }

        return $granted;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function definitions(): array
    {
        /** @var array<string,array<string,mixed>> $definitions */
        $definitions = require CL_APP . '/Data/achievements.php';

        return $definitions;
    }

    /**
     * @param array<int,string> $codes
     * @return array<int,array<string,mixed>>
     */
    public static function describe(array $codes): array
    {
        $definitions = self::definitions();
        $out         = [];

        foreach ($codes as $code) {
            if (isset($definitions[$code])) {
                $out[] = ['code' => $code] + $definitions[$code];
            }
        }

        return $out;
    }
}
