<?php

declare(strict_types=1);

/**
 * Halaman profil: data akun, preferensi, dan perubahan password.
 */

use CyberLab\Auth\Auth;
use CyberLab\Middleware\Guard;
use CyberLab\Services\AuthenticationService;
use CyberLab\Services\DashboardService;
use CyberLab\Services\ProfileService;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\View;

require dirname(__DIR__) . '/app/bootstrap.php';

$user = Guard::requireAuth();

if (is_post()) {
    Csrf::requireValid();

    $action = post_string('action');

    if ($action === 'update_profile') {
        $service = new ProfileService();
        $result  = $service->update((int) $user['id'], [
            'display_name'   => post_string('display_name'),
            'bio'            => post_string('bio'),
            'avatar'         => post_string('avatar', 'neon'),
            'theme'          => post_string('theme', 'dark'),
            'language'       => post_string('language', 'id'),
            'reduced_motion' => isset($_POST['reduced_motion']),
        ]);

        if ($result['ok']) {
            Flash::success($result['message']);
        } else {
            Flash::withErrors($result['errors']);
            Flash::error($result['message']);
        }

        redirect('/profile.php');
    }

    if ($action === 'change_password') {
        $service = new AuthenticationService();
        $result  = $service->changePassword(
            (int) $user['id'],
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['new_password_confirm'] ?? '')
        );

        if ($result['ok']) {
            // Sesi sudah diakhiri oleh service (wajib login ulang dengan password baru).
            Flash::success($result['message']);
            redirect('/login.php');
        }

        Flash::withErrors($result['errors']);
        Flash::error($result['message']);
        redirect('/profile.php');
    }

    Flash::error('Aksi tidak dikenal.');
    redirect('/profile.php');
}

$dashboard = (new DashboardService())->build((int) $user['id']);
$stats     = (new ProfileService())->stats((int) $user['id']);

View::render('profile/index', [
    'title'       => 'Profil',
    'active'      => 'profile',
    'authUser'    => $user,
    'authProfile' => $dashboard['profile'],
    'authSettings' => $dashboard['settings'],
    'dashboard'   => $dashboard,
    'stats'       => $stats,
]);
