<?php

declare(strict_types=1);

namespace CyberLab\Services;

use CyberLab\Repositories\AchievementRepository;
use CyberLab\Repositories\ActivityRepository;
use CyberLab\Repositories\ProfileRepository;
use CyberLab\Repositories\ProgressRepository;
use CyberLab\Repositories\SettingsRepository;
use CyberLab\Repositories\SubmissionRepository;
use CyberLab\Repositories\UserRepository;
use CyberLab\Support\Database;
use PDO;

/**
 * Menyusun data dashboard dari database (tidak ada statistik fiktif).
 */
final class DashboardService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<string,mixed>
     */
    public function build(int $userId): array
    {
        $users        = new UserRepository($this->pdo);
        $profiles     = new ProfileRepository($this->pdo);
        $progressRepo = new ProgressRepository($this->pdo);
        $settingsRepo = new SettingsRepository($this->pdo);
        $achieveRepo  = new AchievementRepository($this->pdo);
        $submissions  = new SubmissionRepository($this->pdo);
        $activity     = new ActivityRepository($this->pdo);

        $user = $users->findById($userId);

        if ($user === null) {
            throw new \RuntimeException('Pengguna tidak ditemukan.');
        }

        unset($user['password_hash']);

        $profile  = $profiles->findByUserId($userId);
        $settings = $settingsRepo->findByUserId($userId);
        $progress = $progressRepo->findByUserId($userId) ?? [
            'total_xp' => 0, 'total_points' => 0, 'current_level' => 1, 'challenges_solved' => 0,
        ];

        $categoryPoints = ChallengeCatalog::pointsByCategory();
        $categoryCounts = ChallengeCatalog::countsByCategory();

        $subsByChallenge = [];
        $perCategory     = [];

        foreach ($submissions->allForUser($userId) as $row) {
            $subsByChallenge[(string) $row['challenge_id']] = $row;

            if (($row['status'] ?? '') !== 'solved') {
                continue;
            }

            $challenge = ChallengeCatalog::find((string) $row['challenge_id']);
            if ($challenge !== null) {
                $category = (string) $challenge['category'];
                $perCategory[$category] = ($perCategory[$category] ?? 0) + 1;
            }
        }

        $recent = [];

        foreach ($submissions->recentSolved($userId, 6) as $row) {
            $challenge = ChallengeCatalog::find((string) $row['challenge_id']);
            if ($challenge === null) {
                continue;
            }

            $recent[] = [
                'id'         => $challenge['id'],
                'title'      => $challenge['title'],
                'category'   => (string) $challenge['category'],
                'points'     => (int) $challenge['points'],
                'attempts'   => (int) $row['attempt_count'],
                'hints_used' => (int) $row['hints_used'],
                'solved_at'  => $row['solved_at'],
            ];
        }

        $categories = [];

        foreach (ChallengeCatalog::categories() as $key => $meta) {
            $total   = (int) ($categoryCounts[$key] ?? 0);
            $solved  = (int) ($perCategory[$key] ?? 0);
            $categories[] = [
                'key'          => $key,
                'label'        => $meta['label'],
                'short'        => $meta['short'],
                'color'        => $meta['color'],
                'icon'         => $meta['icon'],
                'total'        => $total,
                'solved'       => $solved,
                'points_total' => (int) ($categoryPoints[$key] ?? 0),
                'percent'      => $total > 0 ? (int) floor(($solved / $total) * 100) : 0,
            ];
        }

        $earnedCodes = $achieveRepo->codes($userId);
        $definitions = AchievementService::definitions();

        $earned = [];

        foreach ($achieveRepo->forUser($userId) as $row) {
            $code = (string) $row['achievement_code'];
            if (!isset($definitions[$code])) {
                continue;
            }
            $earned[] = ['code' => $code, 'earned_at' => $row['earned_at']] + $definitions[$code];
        }

        $locked = [];

        foreach ($definitions as $code => $definition) {
            if (!in_array($code, $earnedCodes, true)) {
                $locked[] = ['code' => $code] + $definition;
            }
        }

        $level = LevelService::progress((int) $progress['total_xp']);

        return [
            'user'         => $user,
            'profile'      => $profile ?? [
                'display_name' => $user['username'],
                'avatar'       => 'neon',
                'bio'          => null,
            ],
            'settings'     => $settings ?? [
                'theme' => 'dark', 'language' => 'id', 'reduced_motion' => 0,
            ],
            'progress'     => [
                'total_xp'          => (int) $progress['total_xp'],
                'total_points'      => (int) $progress['total_points'],
                'current_level'     => (int) $progress['current_level'],
                'challenges_solved' => (int) $progress['challenges_solved'],
            ],
            'level'        => $level,
            'achievements' => ['earned' => $earned, 'locked' => $locked],
            'recent'       => $recent,
            'activity'     => $activity->recent($userId, 6),
            'categories'   => $categories,
            'submissions'  => $subsByChallenge,
            'catalog'      => [
                'total'        => ChallengeCatalog::totalCount(),
                'total_points' => ChallengeCatalog::totalPoints(),
            ],
            'rank'         => $progressRepo->rank($userId),
            'leaderboard'  => $progressRepo->leaderboard(5),
            'earned_codes' => $earnedCodes,
        ];
    }
}
