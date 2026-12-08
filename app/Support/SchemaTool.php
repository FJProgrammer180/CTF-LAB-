<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Alat bantu pengelolaan berkas skema.
 *
 * schema.sql adalah sumber kebenaran dan memuat CREATE DATABASE + USE.
 * Berkas migrasi dipakai untuk database yang SUDAH dibuat, sehingga kedua
 * perintah tersebut dibuang dan diganti header dokumentasi.
 */
final class SchemaTool
{
    public const MIGRATION_PATH = 'database/migrations/001_initial_schema.sql';

    /**
     * Menghasilkan isi berkas migrasi dari isi schema.sql.
     */
    public static function migrationFromSchema(string $schema): string
    {
        $output = [
            '-- ============================================================================',
            '-- CyberLab V4 — migrasi 001: skema awal',
            '-- ============================================================================',
            '-- BERKAS INI DIHASILKAN OTOMATIS dari database/schema.sql',
            '-- Jangan sunting manual. Regenerasi dengan: php bin/build-migration.php',
            '--',
            '-- Jalankan pada database yang sudah dibuat:',
            '--   mysql -u root -p cyberlab_db < database/migrations/001_initial_schema.sql',
            '-- ============================================================================',
            '',
        ];

        // Hapus seluruh pernyataan CREATE DATABASE / USE (termasuk lanjutan
        // multi-baris seperti DEFAULT CHARACTER SET ... COLLATE ...).
        $sql = (string) preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*$/mi', '', $schema);
        $sql = (string) preg_replace('/^\s*USE\s+`?[A-Za-z0-9_]+`?\s*;\s*$/mi', '', $sql);
        $sql = ltrim($sql);

        foreach (explode("\n", $sql) as $line) {
            $output[] = $line;
        }

        return rtrim(implode("\n", $output)) . "\n";
    }
}
