<?php

declare(strict_types=1);

/**
 * API: ringkasan progres pengguna yang sedang login.
 *
 * Berguna untuk menyegarkan angka pada UI tanpa memuat ulang halaman.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\AchievementService;
use CyberLab\Services\ChallengeService;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = Guard::requireAuth();

$stats = (new ChallengeService())->currentStats((int) $user['id']);

json_response([
    'ok'   => true,
    'data' => [
        'stats'        => $stats,
        'achievements' => AchievementService::describe(
            array_map('strval', array_column(
                (new \CyberLab\Repositories\AchievementRepository())->forUser((int) $user['id']),
                'achievement_code'
            ))
        ),
    ],
]);
