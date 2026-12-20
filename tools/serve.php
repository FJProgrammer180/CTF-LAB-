<?php

declare(strict_types=1);

/**
 * Server pengembangan PHP bawaan (khusus lokal).
 *
 * Penggunaan: php tools/serve.php [port] [host]
 *
 * CATATAN: server bawaan PHP hanya untuk pengembangan. Untuk produksi gunakan
 * Apache/nginx + PHP-FPM dengan document root di folder public/ (lihat README).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Alat ini hanya untuk CLI.\n");
}

$port = (int) ($argv[1] ?? 8000);
$host = (string) ($argv[2] ?? '127.0.0.1');

$public = dirname(__DIR__) . '/public';

fwrite(STDOUT, "CyberLab dev server: http://{$host}:{$port}\n");
fwrite(STDOUT, "Document root      : {$public}\n");
fwrite(STDOUT, "Tekan Ctrl+C untuk berhenti.\n\n");

$command = sprintf(
    '%s -S %s:%d -t %s',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($host),
    $port,
    escapeshellarg($public)
);

passthru($command, $exitCode);
exit((int) $exitCode);
