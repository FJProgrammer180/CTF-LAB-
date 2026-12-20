<?php

declare(strict_types=1);

/**
 * Menghitung hash flag untuk dataset challenge.
 *
 * Flag TIDAK disimpan plaintext di repository. Gunakan skrip ini untuk
 * memperoleh nilai `flag_hash` yang dimasukkan ke app/Data/challenges.php.
 *
 * Penggunaan:
 *   php tools/hash-flag.php 'CYBERLAB{contoh_flag}'
 *   echo 'CYBERLAB{contoh_flag}' | php tools/hash-flag.php --stdin
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Alat ini hanya untuk CLI.\n");
}

$args = $argv ?? [];
array_shift($args);

$stdin = in_array('--stdin', $args, true);

$flag = $stdin
    ? trim((string) stream_get_contents(STDIN))
    : trim(implode(' ', array_filter($args, static fn ($a) => $a !== '--stdin')));

if ($flag === '') {
    fwrite(STDERR, "Penggunaan: php tools/hash-flag.php 'CYBERLAB{...}'\n");
    exit(1);
}

// Normalisasi sama dengan yang dipakai server saat memverifikasi.
$normalized = (string) preg_replace('/\s+/', ' ', trim(str_replace(["\r\n", "\r", "\t"], ' ', $flag)));

fwrite(STDOUT, "flag        : " . $flag . "\n");
fwrite(STDOUT, "normalisasi : " . $normalized . "\n");
fwrite(STDOUT, "flag_hash   : " . hash('sha256', $normalized) . "\n");
