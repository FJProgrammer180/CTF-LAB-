<?php

declare(strict_types=1);

/**
 * Panel admin.
 *
 * Akses hanya untuk role 'admin' yang diverifikasi dari database
 * (Guard::requireAdmin). Semua aksi POST dilindungi token CSRF.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Repositories\UserRepository;
use CyberLab\Services\AdminService;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\View;

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$user = Guard::requireAdmin();

$service = new AdminService();

if (is_post()) {
    Csrf::requireValid();

    $action = post_string('action');
    $target = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);

    if ($target === false || $target === null) {
        Flash::error('ID akun tidak valid.');
        redirect('/admin/index.php');
    }

    switch ($action) {
        case 'toggle_active':
            $result = $service->setActive((int) $user['id'], (int) $target, post_string('activate') === '1');
            break;

        case 'set_role':
            $result = $service->setRole((int) $user['id'], (int) $target, post_string('role'));
            break;

        default:
            $result = ['ok' => false, 'message' => 'Aksi tidak dikenal.'];
    }

    if ($result['ok']) {
        Flash::success($result['message']);
    } else {
        Flash::error($result['message']);
    }

    redirect('/admin/index.php' . (post_string('page') !== '' ? '?page=' . (int) post_string('page') : ''));
}

$page   = max(1, (int) ($_GET['page'] ?? 1));
$search = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$users    = (new UserRepository())->paginate($page, 20, $search);
$overview = $service->overview();

$totalPages = max(1, (int) ceil($users['total'] / 20));

View::render('admin/index', [
    'title'      => 'Admin',
    'active'     => 'admin',
    'authUser'   => $user,
    'authProfile' => ['display_name' => $user['username'], 'avatar' => 'neon'],
    'authSettings' => ['theme' => 'dark', 'reduced_motion' => 0],
    'overview'   => $overview,
    'users'      => $users,
    'page'       => $page,
    'totalPages' => $totalPages,
    'search'     => $search,
]);
