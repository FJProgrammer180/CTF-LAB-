<?php

declare(strict_types=1);

/**
 * Test dukungan PostgreSQL (Supabase) dan sesi berbasis database.
 *
 * Catatan: suite ini berjalan pada database yang dipilih lewat DB_DRIVER.
 * Test di bawah memverifikasi kontrak dialek, keutuhan berkas skema Postgres,
 * kesepadanan tabel, serta penyimpan sesi — bukan koneksi ke server Postgres
 * (itu diuji terpisah bila DB_DRIVER=pgsql tersedia).
 */

use CyberLab\Support\Database;
use CyberLab\Support\DbSessionHandler;
use CyberLab\Support\SchemaTool;
use CyberLab\Support\SessionManager;
use CyberLab\Support\SqlDialect;
use CyberLab\Support\SqlScript;
use CyberLab\Tests\TestCase as T;

return [

    'dialek upsert berbeda antara MySQL dan PostgreSQL' => function (): void {
        T::assertSame(
            'ON DUPLICATE KEY UPDATE user_id = user_id',
            SqlDialect::insertIgnore(['user_id'], 'mysql')
        );
        T::assertSame(
            'ON CONFLICT (user_id, challenge_id) DO NOTHING',
            SqlDialect::insertIgnore(['user_id', 'challenge_id'], 'pgsql')
        );

        // Alias driver postgres/postgresql diperlakukan sama.
        T::assertSame(
            'ON CONFLICT (achievement_code) DO NOTHING',
            SqlDialect::insertIgnore(['achievement_code'], 'postgresql')
        );

        // Target konflik kosong ditolak (mencegah SQL rusak).
        T::assertThrows(InvalidArgumentException::class, static function (): void {
            SqlDialect::insertIgnore([], 'pgsql');
        });
    },

    'fragmen jendela waktu dan lockout mengikuti dialek' => function (): void {
        T::assertSame('(NOW() - INTERVAL :window SECOND)', SqlDialect::nowMinusSeconds(':window', 'mysql'));
        T::assertSame(
            "(NOW() - CAST(:window AS integer) * INTERVAL '1 second')",
            SqlDialect::nowMinusSeconds(':window', 'pgsql')
        );

        $mysqlLock = SqlDialect::lockoutRemainingQuery('identifier', 'mysql');
        T::assertContains('TIMESTAMPDIFF', $mysqlLock);
        T::assertContains('identifier = :value', $mysqlLock);

        $pgLock = SqlDialect::lockoutRemainingQuery('ip_address', 'pgsql');
        T::assertContains('EXTRACT(EPOCH', $pgLock);
        T::assertContains('ip_address = :value', $pgLock);
        T::assertNotContains('TIMESTAMPDIFF', $pgLock);

        T::assertContains('INTERVAL 2 DAY', SqlDialect::cleanupAttemptsQuery('mysql'));
        T::assertContains("INTERVAL '2 days'", SqlDialect::cleanupAttemptsQuery('pgsql'));
    },

    'DSN PostgreSQL memuat sslmode dan mendukung koneksi tanpa nama database' => function (): void {
        $dsn = Database::buildDsn('pgsql', [
            'host'    => 'db.contoh.supabase.co',
            'port'    => 6543,
            'name'    => 'postgres',
            'sslmode' => 'require',
        ]);

        T::assertSame(
            'pgsql:host=db.contoh.supabase.co;port=6543;dbname=postgres;sslmode=require;connect_timeout=5',
            $dsn
        );

        // DSN root (dipakai saat membuat database test) tanpa dbname.
        T::assertSame(
            'mysql:host=127.0.0.1;port=3306;charset=utf8mb4',
            Database::buildDsn('mysql', ['host' => '127.0.0.1', 'port' => 3306, 'name' => '', 'charset' => 'utf8mb4'])
        );

        T::assertSame('pgsql', Database::normalizeDriver('postgres'));
        T::assertSame('pgsql', Database::normalizeDriver('PostgreSQL'));
        T::assertSame('mysql', Database::normalizeDriver('mysql'));
        T::assertSame('mysql', Database::normalizeDriver('sqlite'));

        // Atribut MySQL memakai prepared statement asli; Postgres tidak
        // menerima ATTR_EMULATE_PREPARES sehingga kuncinya tidak boleh ada.
        T::assertTrue(array_key_exists(PDO::ATTR_EMULATE_PREPARES, Database::attributes('mysql')));
        T::assertFalse(array_key_exists(PDO::ATTR_EMULATE_PREPARES, Database::attributes('pgsql')));
    },

    'pemecah skrip SQL menghormati string, komentar, dan blok dolar' => function (): void {
        $script = <<<'SQL'
-- komentar; dengan titik koma
CREATE TABLE a (id int);

INSERT INTO a VALUES ('x;y');

/* blok; komentar */
CREATE OR REPLACE FUNCTION f() RETURNS trigger AS $$
BEGIN
    NEW.x := 1; RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE INDEX i ON a (id)
SQL;

        $parts = SqlScript::split($script);

        T::assertSame(4, count($parts), 'Harus terpecah menjadi 4 pernyataan.');
        T::assertSame('CREATE TABLE a (id int)', $parts[0]);
        T::assertSame("INSERT INTO a VALUES ('x;y')", $parts[1]);
        T::assertContains('BEGIN', $parts[2]);
        T::assertContains('$$', $parts[2]);
        T::assertContains('LANGUAGE plpgsql', $parts[2]);
        T::assertSame('CREATE INDEX i ON a (id)', $parts[3]);

        foreach ($parts as $part) {
            T::assertFalse(str_ends_with($part, ';'), 'Pernyataan tidak boleh menyisakan titik koma.');
        }
    },

    'skema PostgreSQL utuh, idempoten, dan sinkron dengan berkas migrasi' => function (): void {
        $path = CL_ROOT . '/' . SchemaTool::schemaPath('pgsql');
        T::assertTrue(is_file($path), 'Berkas skema Postgres harus ada: ' . $path);

        $schema     = (string) file_get_contents($path);
        $statements = SqlScript::split($schema);

        T::assertGreaterThan(25, count($statements), 'Skema Postgres harus memuat seluruh tabel + index + trigger.');

        // Postgres terkelola: tidak boleh ada CREATE DATABASE/USE.
        foreach ($statements as $statement) {
            T::assertFalse(
                (bool) preg_match('/^\s*(CREATE\s+DATABASE|USE)\b/i', $statement),
                'Skema Postgres tidak boleh memuat CREATE DATABASE/USE: ' . substr($statement, 0, 40)
            );
        }

        T::assertContains('serial', $schema);
        T::assertContains('timestamptz', $schema);
        T::assertContains("CONSTRAINT ck_users_role CHECK (role IN ('user', 'admin'))", $schema);
        T::assertContains("CHECK (status IN ('in_progress', 'solved'))", $schema);

        // Pernyataan (bukan komentar dokumentasi) tidak boleh membawa sintaks MySQL.
        foreach ($statements as $statement) {
            T::assertNotContains('AUTO_INCREMENT', $statement);
            T::assertNotContains('ENGINE=', $statement);
            T::assertNotContains('`', $statement, 'Skema Postgres tidak boleh memakai backtick.');
        }

        // Fungsi + trigger updated_at harus utuh dalam satu pernyataan.
        $hasFunction = false;
        $triggerCount = 0;

        foreach ($statements as $statement) {
            if (str_contains($statement, 'CREATE OR REPLACE FUNCTION cyberlab_touch_updated_at')) {
                $hasFunction = true;
                T::assertContains('LANGUAGE plpgsql', $statement);
            }

            if (preg_match('/^CREATE TRIGGER /', $statement) === 1) {
                $triggerCount++;
            }
        }

        T::assertTrue($hasFunction, 'Fungsi trigger updated_at harus ada.');
        T::assertSame(5, $triggerCount, 'Trigger updated_at harus terpasang di 5 tabel.');

        // Migrasi yang dibangun harus identik dengan berkas yang di-commit.
        $migrationPath = CL_ROOT . '/' . SchemaTool::migrationPath('pgsql');
        T::assertTrue(is_file($migrationPath), 'Berkas migrasi Postgres harus ada: ' . $migrationPath);
        T::assertSame(
            SchemaTool::migrationFromSchema($schema, 'pgsql'),
            (string) file_get_contents($migrationPath),
            'Migrasi Postgres harus sinkron; jalankan php bin/build-migration.php'
        );
    },

    'tabel dan unique key PostgreSQL sepadan dengan skema MySQL' => function (): void {
        $mysql = (string) file_get_contents(CL_ROOT . '/database/schema.sql');
        $pgsql = (string) file_get_contents(CL_ROOT . '/' . SchemaTool::schemaPath('pgsql'));

        $tables = static function (string $sql): array {
            preg_match_all('/CREATE TABLE IF NOT EXISTS [`"]?([A-Za-z0-9_]+)[`"]?/', $sql, $matches);
            $names = array_values(array_unique($matches[1]));
            sort($names);

            return $names;
        };

        T::assertSame($tables($mysql), $tables($pgsql), 'Daftar tabel kedua skema harus sama.');

        // Unique key yang menjadi target ON CONFLICT di repository.
        T::assertContains('uq_submission_user_challenge', $pgsql);
        T::assertContains('(user_id, challenge_id)', $pgsql);
        T::assertContains('uq_achievements_user_code', $pgsql);
        T::assertContains('(user_id, achievement_code)', $pgsql);
        T::assertContains('uq_imports_user_payload', $pgsql);
        T::assertContains('(user_id, payload_hash)', $pgsql);
        T::assertContains('uq_progress_user', $pgsql);

        // Tabel sesi harus ada di dua skema (SESSION_DRIVER=database).
        T::assertTrue(in_array('sessions', $tables($mysql), true), 'Tabel sessions harus ada di skema MySQL.');
        T::assertTrue(in_array('sessions', $tables($pgsql), true), 'Tabel sessions harus ada di skema Postgres.');
    },

    'sesi berbasis database dapat ditulis, dibaca, dan dihapus' => function (): void {
        $pdo     = test_pdo();
        $handler = new DbSessionHandler($pdo, 3600);
        $id      = 'uji-' . bin2hex(random_bytes(8));

        T::assertSame('', $handler->read($id), 'Sesi tidak dikenal harus dibaca sebagai string kosong.');
        T::assertTrue($handler->write($id, 'cyberlab_auth|i:1;'));

        T::assertSame('cyberlab_auth|i:1;', $handler->read($id));

        // Tulis ulang (idempoten, bukan duplikat).
        T::assertTrue($handler->write($id, 'cyberlab_auth|i:2;'));
        T::assertSame('cyberlab_auth|i:2;', $handler->read($id));

        $count = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE id = :id');
        $count->execute([':id' => $id]);
        T::assertSame(1, (int) $count->fetchColumn(), 'Satu id sesi hanya boleh punya satu baris.');

        T::assertTrue($handler->destroy($id));
        T::assertSame('', $handler->read($id));
    },

    'sesi kedaluwarsa tidak dibaca dan dibersihkan oleh gc' => function (): void {
        $pdo     = test_pdo();
        $handler = new DbSessionHandler($pdo, 60);
        $id      = 'uji-gc-' . bin2hex(random_bytes(8));

        $handler->write($id, 'data|s:3:"lama";');

        $stmt = $pdo->prepare('UPDATE sessions SET last_activity = :activity WHERE id = :id');
        $stmt->execute([':activity' => time() - 7200, ':id' => $id]);

        T::assertSame('', $handler->read($id), 'Sesi yang melewati lifetime harus dianggap kosong.');

        $deleted = $handler->gc(0);
        T::assertTrue($deleted === false || $deleted >= 1, 'gc harus menghapus minimal satu baris.');

        $count = $pdo->prepare('SELECT COUNT(*) FROM sessions WHERE id = :id');
        $count->execute([':id' => $id]);
        T::assertSame(0, (int) $count->fetchColumn());
    },

    'driver sesi dipilih lewat SESSION_DRIVER' => function (): void {
        $original = getenv('SESSION_DRIVER');

        putenv('SESSION_DRIVER=database');
        T::assertSame('database', SessionManager::driver());

        putenv('SESSION_DRIVER=db');
        T::assertSame('database', SessionManager::driver());

        putenv('SESSION_DRIVER=file');
        T::assertSame('file', SessionManager::driver());

        // Nilai tak dikenal jatuh ke penyimpanan berkas (aman sebagai default).
        putenv('SESSION_DRIVER=redis');
        T::assertSame('file', SessionManager::driver());

        if ($original === false) {
            putenv('SESSION_DRIVER');
        } else {
            putenv('SESSION_DRIVER=' . $original);
        }
    },

    'konfigurasi Vercel memakai runtime PHP dan menyertakan berkas aplikasi' => function (): void {
        $path = CL_ROOT . '/vercel.json';
        T::assertTrue(is_file($path), 'vercel.json harus ada di root repository.');

        $config = json_decode((string) file_get_contents($path), true);
        T::assertTrue(is_array($config), 'vercel.json harus JSON yang valid.');

        $encoded = (string) json_encode($config, JSON_UNESCAPED_SLASHES);

        T::assertContains('vercel-php', $encoded, 'Runtime PHP komunitas harus dideklarasikan.');
        T::assertTrue(isset($config['builds']) && is_array($config['builds']), 'Harus memakai blok builds.');
        T::assertGreaterThan(0, count($config['builds']));
        T::assertTrue(isset($config['routes']) && is_array($config['routes']), 'Harus ada routes ke public/.');

        // Berkas aplikasi wajib ikut dibundel ke function PHP.
        T::assertContains('includeFiles', $encoded);
        T::assertContains('app/**', $encoded);
        T::assertContains('config/**', $encoded);
    },

];
