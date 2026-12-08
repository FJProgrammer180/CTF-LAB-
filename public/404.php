<?php

declare(strict_types=1);

/**
 * Halaman 404.
 *
 * Dipakai sebagai ErrorDocument pada Apache (.htaccess) dan dapat dipanggil
 * langsung. Tidak pernah menampilkan detail internal.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

http_status(404);
http_header('Content-Type: text/html; charset=UTF-8');
http_header('Cache-Control: no-store');

require CL_APP . '/Views/errors/404.php';
