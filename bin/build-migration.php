<?php

declare(strict_types=1);

/**
 * Membuat database/migrations/001_initial_schema.sql dari database/schema.sql.
 *
 * Penggunaan: php bin/build-migration.php
 */

use CyberLab\Support\SchemaTool;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("build-migration hanya dapat dijalankan dari command line.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

$root   = dirname(__DIR__);
$source = $root . '/database/schema.sql';
$target = $root . '/' . SchemaTool::MIGRATION_PATH;

$schema = @file_get_contents($source);

if ($schema === false) {
    fwrite(STDERR, "Tidak dapat membaca database/schema.sql\n");
    exit(1);
}

$content = SchemaTool::migrationFromSchema($schema);

$directory = dirname($target);

if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
    fwrite(STDERR, "Tidak dapat membuat folder " . $directory . "\n");
    exit(1);
}

if (@file_put_contents($target, $content) === false) {
    fwrite(STDERR, "Tidak dapat menulis " . $target . "\n");
    exit(1);
}

fwrite(STDOUT, "✓ Migrasi dibuat: " . SchemaTool::MIGRATION_PATH . ' (' . strlen($content) . " byte)\n");
exit(0);
