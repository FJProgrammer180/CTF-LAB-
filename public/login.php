<?php

declare(strict_types=1);

/**
 * Halaman login (database-backed).
 */

use CyberLab\Auth\Auth;
use CyberLab\Middleware\Guard;
use CyberLab\Services\AuthenticationService;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\SessionManager;
use CyberLab\Support\View;

require dirname(__DIR__) . '/app/bootstrap.php';

SessionManager::start();
Guard::requireGuest();

if (is_post()) {
    Csrf::requireValid();

    $service = new AuthenticationService();
    $result  = $service->attempt(
        post_string('login'),
        (string) ($_POST['password'] ?? ''),
        $service->clientIp()
    );

    if ($result['ok']) {
        $intended = $_SESSION['_intended'] ?? null;
        unset($_SESSION['_intended']);

        Flash::clear();

        $target = is_string($intended) && $intended !== '' && str_starts_with($intended, '/')
            ? $intended
            : '/';

        redirect($target);
    }

    Flash::error($result['message']);
    Flash::withInput(['login' => post_string('login')]);
    redirect('/login.php');
}

View::setLayout('layout_auth');
View::render('auth/login', [
    'title' => 'Masuk',
    'authUser' => null,
    'authProfile' => null,
    'authSettings' => null,
]);
