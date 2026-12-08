<?php

declare(strict_types=1);

/**
 * Membuat berkas migrasi dari berkas skema:
 *   database/schema.sql       -> database/migrations/001_initial_schema.sql
 *   database/schema.pgsql.sql -> database/migrations/001_initial_schema.pgsql.sql
 *
 * Penggunaan: php bin/build-migration.php
 */

use CyberLab\Support\SchemaTool;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("build-migration hanya dapat dijalankan dari command line.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

$root = dirname(__DIR__);

foreach (['mysql', 'pgsql'] as $driver) {
    $sourcePath = $root . '/' . SchemaTool::schemaPath($driver);
    $targetPath = $root . '/' . SchemaTool::migrationPath($driver);

    $schema = @file_get_contents($sourcePath);

    if ($schema === false) {
        fwrite(STDERR, 'Tidak dapat membaca ' . SchemaTool::schemaPath($driver) . "\n");
        exit(1);
    }

    $content   = SchemaTool::migrationFromSchema($schema, $driver);
    $directory = dirname($targetPath);

    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        fwrite(STDERR, 'Tidak dapat membuat folder ' . $directory . "\n");
        exit(1);
    }

    if (@file_put_contents($targetPath, $content) === false) {
        fwrite(STDERR, 'Tidak dapat menulis ' . $targetPath . "\n");
        exit(1);
    }

    fwrite(STDOUT, '✓ Migrasi dibuat: ' . SchemaTool::migrationPath($driver) . ' (' . strlen($content) . " byte)\n");
}

exit(0);
