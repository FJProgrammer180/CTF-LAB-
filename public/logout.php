<?php

declare(strict_types=1);

/**
 * Logout: hanya menerima POST + token CSRF.
 *
 * Sesi dihapus di server, data autentikasi dibersihkan, cookie sesi
 * dikedaluwarsakan, lalu pengguna diarahkan ke halaman login.
 */

use CyberLab\Auth\Auth;
use CyberLab\Support\Csrf;
use CyberLab\Support\Flash;
use CyberLab\Support\SessionManager;

require dirname(__DIR__) . '/app/bootstrap.php';

SessionManager::start();

if (!is_post()) {
    // GET tidak mengakhiri sesi (mencegah logout via <img src> / prefetch).
    redirect('/');
}

Csrf::requireValid();

Auth::logout('manual');
SessionManager::destroy();

// Sesi baru hanya untuk membawa pesan flash.
SessionManager::start(true);
Flash::clear();
Flash::success('Anda telah keluar. Sesi berhasil diakhiri.');

redirect('/login.php');
