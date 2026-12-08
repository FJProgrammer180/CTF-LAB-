<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Alat bantu pengelolaan berkas skema.
 *
 * database/schema.sql       = sumber kebenaran MySQL/MariaDB (memuat CREATE DATABASE + USE)
 * database/schema.pgsql.sql = sumber kebenaran PostgreSQL
 *
 * Berkas migrasi dipakai untuk database yang SUDAH dibuat, sehingga perintah
 * CREATE DATABASE / USE dibuang dan diganti header dokumentasi.
 */
final class SchemaTool
{
    public const MIGRATION_PATH = 'database/migrations/001_initial_schema.sql';

    public const PGSQL_SCHEMA_PATH = 'database/schema.pgsql.sql';

    public const PGSQL_MIGRATION_PATH = 'database/migrations/001_initial_schema.pgsql.sql';

    /**
     * Path berkas skema sumber untuk driver tertentu.
     */
    public static function schemaPath(string $driver = 'mysql'): string
    {
        return $driver === 'pgsql' ? self::PGSQL_SCHEMA_PATH : 'database/schema.sql';
    }

    /**
     * Path berkas migrasi untuk driver tertentu.
     */
    public static function migrationPath(string $driver = 'mysql'): string
    {
        return $driver === 'pgsql' ? self::PGSQL_MIGRATION_PATH : self::MIGRATION_PATH;
    }

    /**
     * Menghasilkan isi berkas migrasi dari isi schema.
     */
    public static function migrationFromSchema(string $schema, string $driver = 'mysql'): string
    {
        return $driver === 'pgsql'
            ? self::pgsqlMigrationFromSchema($schema)
            : self::mysqlMigrationFromSchema($schema);
    }

    private static function mysqlMigrationFromSchema(string $schema): string
    {
        $output = [
            '-- ============================================================================',
            '-- CyberLab V4 — migrasi 001: skema awal (MySQL/MariaDB)',
            '-- ============================================================================',
            '-- BERKAS INI DIHASILKAN OTOMATIS dari database/schema.sql',
            '-- Jangan sunting manual. Regenerasi dengan: php bin/build-migration.php',
            '--',
            '-- Jalankan pada database yang sudah dibuat:',
            '--   mysql -u root -p cyberlab_db < database/migrations/001_initial_schema.sql',
            '-- ============================================================================',
            '',
        ];

        return self::render($output, $schema);
    }

    private static function pgsqlMigrationFromSchema(string $schema): string
    {
        $output = [
            '-- ============================================================================',
            '-- CyberLab V4 — migrasi 001: skema awal (PostgreSQL)',
            '-- ============================================================================',
            '-- BERKAS INI DIHASILKAN OTOMATIS dari database/schema.pgsql.sql',
            '-- Jangan sunting manual. Regenerasi dengan: php bin/build-migration.php',
            '--',
            '-- Jalankan pada database yang sudah dibuat (Supabase/Neon/Postgres lokal):',
            '--   psql "$DATABASE_URL" -f database/migrations/001_initial_schema.pgsql.sql',
            '-- ============================================================================',
            '',
        ];

        return self::render($output, $schema);
    }

    /**
     * @param list<string> $header
     */
    private static function render(array $header, string $schema): string
    {
        // Hapus seluruh pernyataan CREATE DATABASE / USE (termasuk lanjutan
        // multi-baris seperti DEFAULT CHARACTER SET ... COLLATE ...).
        $sql = (string) preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;\s*$/mi', '', $schema);
        $sql = (string) preg_replace('/^\s*USE\s+`?[A-Za-z0-9_]+`?\s*;\s*$/mi', '', $sql);
        $sql = ltrim($sql);

        $lines = $header;

        foreach (explode("\n", $sql) as $line) {
            $lines[] = $line;
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }
}
