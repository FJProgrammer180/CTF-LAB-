<?php

declare(strict_types=1);

/**
 * Test pengerasan tambahan: header keamanan, halaman error, dan berkas publik.
 */

use CyberLab\Tests\TestCase as T;

return [

    'header keamanan memuat nosniff, frame options, dan CSP ketat' => function (): void {
        $headers = security_headers();

        T::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? null);
        T::assertSame('SAMEORIGIN', $headers['X-Frame-Options'] ?? null);
        T::assertSame('strict-origin-when-cross-origin', $headers['Referrer-Policy'] ?? null);

        $csp = (string) ($headers['Content-Security-Policy'] ?? '');

        T::assertContains("default-src 'self'", $csp);
        T::assertContains("object-src 'none'", $csp);
        T::assertContains("base-uri 'none'", $csp);
        T::assertContains("frame-ancestors 'self'", $csp);
        T::assertContains("script-src 'self'", $csp);
        T::assertNotContains("script-src 'self' 'unsafe-inline'", $csp, 'Skrip inline harus dilarang');
        T::assertNotContains('unsafe-eval', $csp);
    },

    'halaman error 403, 404, dan 500 tersedia' => function (): void {
        foreach (['403.php', '404.php', '500.php'] as $view) {
            T::assertTrue(is_file(CL_APP . '/Views/errors/' . $view), 'View error hilang: ' . $view);
        }

        T::assertTrue(is_file(CL_ROOT . '/public/404.php'), 'public/404.php harus ada');
    },

    'public/.htaccess memuat aturan keamanan dasar' => function (): void {
        $htaccess = (string) file_get_contents(CL_ROOT . '/public/.htaccess');

        T::assertContains('Options -Indexes', $htaccess);
        T::assertContains('ErrorDocument 404 /404.php', $htaccess);
        T::assertContains('X-Content-Type-Options', $htaccess);
        T::assertContains('<FilesMatch "^\\.">', $htaccess);
    },

    'bootstrap data dikirim sebagai JSON island, bukan skrip inline' => function (): void {
        $layout = (string) file_get_contents(CL_APP . '/Views/layout.php');

        T::assertContains('type="application/json" id="cyberlab-data"', $layout);
        T::assertNotContains('window.CYBERLAB =', $layout, 'Jangan menulis skrip inline');

        // Aset JS harus membaca JSON island tersebut.
        $app = (string) file_get_contents(CL_ROOT . '/public/assets/js/app.js');
        T::assertContains("getElementById('cyberlab-data')", $app);
    },

    'robot dan halaman 404 tidak membocorkan struktur internal' => function (): void {
        $robots = (string) file_get_contents(CL_ROOT . '/public/robots.txt');

        T::assertContains('Disallow: /', $robots);

        $notFound = (string) file_get_contents(CL_APP . '/Views/errors/404.php');
        T::assertNotContains('storage/', $notFound);
        T::assertNotContains('CL_ROOT', $notFound);
    },

    'aset statis tidak memuat sumber daya eksternal' => function (): void {
        $css = (string) file_get_contents(CL_ROOT . '/public/assets/css/app.css');

        T::assertTrue(stripos($css, 'http://') === false, 'CSS tidak boleh memuat http:// eksternal');
        T::assertTrue(stripos($css, 'https://') === false, 'CSS tidak boleh memuat https:// eksternal');
        T::assertTrue(stripos($css, '@import') === false, 'CSS tidak boleh memakai @import');
    },

];
