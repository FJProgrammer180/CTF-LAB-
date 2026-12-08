<?php

declare(strict_types=1);

/**
 * CyberLab — workstation (halaman terproteksi).
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\ChallengeCatalog;
use CyberLab\Services\DashboardService;
use CyberLab\Support\View;

require dirname(__DIR__) . '/app/bootstrap.php';

// Otorisasi sisi server: pengunjung tanpa sesi valid selalu diarahkan ke login.
$user = Guard::requireAuth();

try {
    $dashboard = (new DashboardService())->build((int) $user['id']);
} catch (Throwable $e) {
    \CyberLab\Support\Logger::exception($e, 'Gagal memuat dashboard');
    http_status(500);
    http_header('Content-Type: text/html; charset=UTF-8');
    require CL_APP . '/Views/errors/500.php';
    exit;
}

$challenges = ChallengeCatalog::publicList();

$solvedMeta = [];

foreach ($dashboard['submissions'] as $challengeId => $row) {
    $solvedMeta[(string) $challengeId] = [
        'status'      => (string) $row['status'],
        'attempts'    => (int) $row['attempt_count'],
        'hints_used'  => (int) $row['hints_used'],
        'solved_at'   => $row['solved_at'],
    ];
}

$bootstrap = [
    'csrf'     => csrf_token(),
    'user'     => [
        'id'           => (int) $user['id'],
        'username'     => (string) $user['username'],
        'display_name' => (string) $dashboard['profile']['display_name'],
        'role'         => (string) $user['role'],
        'avatar'       => (string) $dashboard['profile']['avatar'],
    ],
    'api'      => [
        'submitFlag'  => url('/api/submit-flag.php'),
        'hint'        => url('/api/hint.php'),
        'importLocal' => url('/api/import-local.php'),
    ],
    'stats'    => $dashboard['progress'] + ['rank' => $dashboard['rank'], 'level' => $dashboard['level']],
    'catalog'  => $dashboard['catalog'],
    'challenges' => array_map(static function (array $challenge): array {
        return [
            'id'         => (string) $challenge['id'],
            'title'      => (string) $challenge['title'],
            'category'   => (string) $challenge['category'],
            'points'     => (int) $challenge['points'],
            'difficulty' => (string) $challenge['difficulty'],
            'hint_count' => (int) ($challenge['hint_count'] ?? 0),
        ];
    }, $challenges),
    'submissions' => $solvedMeta,
    'achievements' => $dashboard['achievements']['earned'],
    'localImport'  => [
        'keys'     => (array) \CyberLab\Support\Config::get('app.local_import.storage_keys', []),
        'backupKey' => (string) \CyberLab\Support\Config::get('app.local_import.backup_key', 'cyberlab_progress_backup_v1'),
    ],
];

View::render('dashboard/index', [
    'title'      => 'Workstation',
    'active'     => 'overview',
    'authUser'   => $user,
    'authProfile' => $dashboard['profile'],
    'authSettings' => $dashboard['settings'],
    'dashboard'  => $dashboard,
    'challenges' => $challenges,
    'bootstrap'  => $bootstrap,
    'includeTerminal' => true,
]);
