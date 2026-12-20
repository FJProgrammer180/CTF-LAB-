<?php

declare(strict_types=1);

/**
 * Halaman registrasi akun.
 */

use CyberLab\Middleware\Guard;
use CyberLab\Services\RegistrationService;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\SessionManager;
use CyberLab\Support\View;

require dirname(__DIR__) . '/app/bootstrap.php';

SessionManager::start();
Guard::requireGuest();

if (is_post()) {
    Csrf::requireValid();

    $service = new RegistrationService();
    $result  = $service->register([
        'username'         => post_string('username'),
        'email'            => post_string('email'),
        'password'         => (string) ($_POST['password'] ?? ''),
        'password_confirm' => (string) ($_POST['password_confirm'] ?? ''),
        'terms'            => $_POST['terms'] ?? null,
    ], (new \CyberLab\Services\AuthenticationService())->clientIp());

    if ($result['ok']) {
        Flash::success($result['message']);
        redirect('/login.php');
    }

    Flash::withErrors($result['errors']);
    Flash::withInput([
        'username' => post_string('username'),
        'email'    => post_string('email'),
        'terms'    => isset($_POST['terms']) ? '1' : '',
    ]);
    Flash::error($result['message']);
    redirect('/register.php');
}

View::setLayout('layout_auth');
View::render('auth/register', [
    'title' => 'Registrasi',
    'authUser' => null,
    'authProfile' => null,
    'authSettings' => null,
]);
