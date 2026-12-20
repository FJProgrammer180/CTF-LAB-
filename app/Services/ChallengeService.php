<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Support\Database;
use CyberLab\Support\Logger;
use PDO;
use Throwable;

/**
 * Logika penyelesaian challenge.
 *
 * Semua hadiah (poin, XP, achievement) dihitung dari dataset server dan
 * disimpan di dalam satu transaksi. Klien tidak pernah mengirim poin/XP/status.
 */
final class ChallengeService
{
    private PDO $pdo;

    private SubmissionRepository $submissions;

    private ProgressRepository $progress;

    private ActivityRepository $activity;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo         = $pdo ?? Database::connection();
        $this->submissions = new SubmissionRepository($this->pdo);
        $this->progress    = new ProgressRepository($this->pdo);
        $this->activity    = new ActivityRepository($this->pdo);
    }

    /**
     * @return array{ok:bool, status:string, message:string, data:array<string,mixed>}
     */
    public function submit(int $userId, string $challengeId, string $submittedFlag): array
    {
        $challenge = ChallengeCatalog::find($challengeId);

        if ($challenge === null) {
            return [
                'ok'      => false,
                'status'  => 'unknown_challenge',
                'message' => 'Challenge tidak dikenal.',
                'data'    => [],
            ];
        }

        $existing = $this->submissions->find($userId, $challengeId);

        if ($existing !== null && $existing['status'] === 'solved') {
            return [
                'ok'      => true,
                'status'  => 'already_solved',
                'message' => 'Challenge ini sudah Anda selesaikan sebelumnya. Tidak ada hadiah tambahan.',
                'data'    => $this->currentStats($userId),
            ];
        }

        if (!ChallengeCatalog::verifyFlag($challengeId, $submittedFlag)) {
            $attempts = $this->submissions->registerAttempt($userId, $challengeId);

            $this->safeLog($userId, 'challenge_attempt', 'Percobaan salah: ' . $challenge['title']);

            return [
                'ok'      => false,
                'status'  => 'incorrect',
                'message' => 'Flag salah. Periksa kembali hasil decoding Anda.',
                'data'    => [
                    'attempts'  => $attempts,
                    'hint_used' => (int) ($existing['hints_used'] ?? 0),
                ],
            ];
        }

        try {
            $result = Database::transaction(function (PDO $pdo) use ($userId, $challenge): array {
                $submissions  = new SubmissionRepository($pdo);
                $progressRepo = new ProgressRepository($pdo);
                $activityRepo = new ActivityRepository($pdo);

                $row = $submissions->find($userId, (string) $challenge['id']);

                if ($row !== null && $row['status'] === 'solved') {
                    // Sudah diselesaikan pada request lain (race) — jangan hadiahkan lagi.
                    return ['duplicate' => true];
                }

                $hints = (int) ($row['hints_used'] ?? 0);

                // Penalti hint: -15% poin dan -10% XP per hint, minimal 40% poin.
                $pointMultiplier = max(0.4, 1 - (0.15 * $hints));
                $xpMultiplier    = max(0.5, 1 - (0.10 * $hints));

                $awardedPoints = (int) floor(((int) $challenge['points']) * $pointMultiplier);
                $awardedXp     = (int) floor(((int) $challenge['xp']) * $xpMultiplier);

                $marked = $submissions->markSolved($userId, (string) $challenge['id']);

                if (!$marked) {
                    return ['duplicate' => true];
                }

                $progress = $progressRepo->findByUserId($userId);

                if ($progress === null) {
                    $progressRepo->createDefault($userId);
                    $progress = $progressRepo->findByUserId($userId);
                }

                $previousXp    = (int) ($progress['total_xp'] ?? 0);
                $previousLevel = (int) ($progress['current_level'] ?? 1);

                $newXp    = $previousXp + $awardedXp;
                $newLevel = LevelService::levelForXp($newXp);

                $progressRepo->addRewards($userId, $awardedXp, $awardedPoints, 1, $newLevel);

                $achievementService = new AchievementService();
                $grantedCodes       = $achievementService->evaluate($userId, $pdo);

                $activityRepo->log($userId, 'challenge_solved', (string) $challenge['title']);

                return [
                    'duplicate'      => false,
                    'awarded_points' => $awardedPoints,
                    'awarded_xp'     => $awardedXp,
                    'hints'          => $hints,
                    'new_level'      => $newLevel,
                    'level_up'       => $newLevel > $previousLevel,
                    'achievements'   => $grantedCodes,
                ];
            });
        } catch (Throwable $e) {
            Logger::exception($e, 'Gagal menyimpan hasil challenge');

            return [
                'ok'      => false,
                'status'  => 'storage_error',
                'message' => 'Progres tidak dapat disimpan karena gangguan database. Transaksi dibatalkan, silakan coba lagi.',
                'data'    => [],
            ];
        }

        if (($result['duplicate'] ?? false) === true) {
            return [
                'ok'      => true,
                'status'  => 'already_solved',
                'message' => 'Challenge ini sudah Anda selesaikan sebelumnya. Tidak ada hadiah tambahan.',
                'data'    => $this->currentStats($userId),
            ];
        }

        $stats = $this->currentStats($userId);

        return [
            'ok'      => true,
            'status'  => 'solved',
            'message' => sprintf(
                'Flag benar! +%d poin dan +%d XP.',
                (int) $result['awarded_points'],
                (int) $result['awarded_xp']
            ),
            'data'    => array_merge($stats, [
                'awarded_points'    => (int) $result['awarded_points'],
                'awarded_xp'        => (int) $result['awarded_xp'],
                'hints_used'        => (int) $result['hints'],
                'level_up'          => (bool) $result['level_up'],
                'new_achievements'  => AchievementService::describe((array) $result['achievements']),
            ]),
        ];
    }

    /**
     * Mengungkap satu hint dan mencatat pemakaiannya di server.
     *
     * @return array{ok:bool, message:string, data:array<string,mixed>}
     */
    public function revealHint(int $userId, string $challengeId, int $index): array
    {
        $challenge = ChallengeCatalog::find($challengeId);

        if ($challenge === null) {
            return ['ok' => false, 'message' => 'Challenge tidak dikenal.', 'data' => []];
        }

        $hints = (array) $challenge['hints'];

        if (!isset($hints[$index])) {
            return ['ok' => false, 'message' => 'Hint tidak tersedia.', 'data' => []];
        }

        $existing = $this->submissions->find($userId, $challengeId);

        if ($existing !== null && $existing['status'] === 'solved') {
            return [
                'ok'      => true,
                'message' => 'Challenge sudah selesai.',
                'data'    => [
                    'hint'       => $hints[$index],
                    'index'      => $index,
                    'hints_used' => (int) $existing['hints_used'],
                    'hint_count' => count($hints),
                ],
            ];
        }

        $used = $this->submissions->addHint($userId, $challengeId, count($hints));

        return [
            'ok'      => true,
            'message' => 'Hint dibuka. Poin yang diperoleh akan berkurang 15% untuk setiap hint.',
            'data'    => [
                'hint'       => $hints[$index],
                'index'      => $index,
                'hints_used' => $used,
                'hint_count' => count($hints),
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function currentStats(int $userId): array
    {
        $progress = $this->progress->findByUserId($userId) ?? [
            'total_xp' => 0, 'total_points' => 0, 'current_level' => 1, 'challenges_solved' => 0,
        ];

        $level = LevelService::progress((int) $progress['total_xp']);

        return [
            'total_xp'          => (int) $progress['total_xp'],
            'total_points'      => (int) $progress['total_points'],
            'current_level'     => (int) $progress['current_level'],
            'challenges_solved' => (int) $progress['challenges_solved'],
            'level'             => $level,
            'solved_ids'        => $this->submissions->solvedChallengeIds($userId),
        ];
    }

    private function safeLog(int $userId, string $type, string $detail): void
    {
        try {
            $this->activity->log($userId, $type, $detail);
        } catch (Throwable $e) {
            Logger::exception($e, 'Gagal menulis activity log');
        }
    }
}
