<?php

declare(strict_types=1);

namespace CyberLab\Support;

use PDO;
use SessionHandlerInterface;

/**
 * Penyimpan sesi berbasis database.
 *
 * Diperlukan pada hosting tanpa filesystem persisten (mis. platform serverless
 * seperti Vercel) dan pada deployment multi-instance, karena berkas sesi
 * hilang/terpisah antar instance sehingga pengguna terus ter-logout.
 *
 * Dipilih lewat SESSION_DRIVER=database. Payload sesi tetap dienkripsi oleh
 * PHP? Tidak — PHP menyimpan payload sesi apa adanya; karena itu tabel
 * `sessions` hanya boleh dapat diakses oleh user database aplikasi.
 */
final class DbSessionHandler implements SessionHandlerInterface
{
    private PDO $pdo;

    private int $lifetime;

    public function __construct(PDO $pdo, int $lifetimeSeconds = 43200)
    {
        $this->pdo      = $pdo;
        $this->lifetime = max(60, $lifetimeSeconds);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $stmt = $this->pdo->prepare(
            'SELECT payload FROM sessions WHERE id = :id AND last_activity >= :cutoff'
        );
        $stmt->bindValue(':id', $id);
        $stmt->bindValue(':cutoff', $this->cutoff(), PDO::PARAM_INT);
        $stmt->execute();

        $payload = $stmt->fetchColumn();

        return is_string($payload) ? $payload : '';
    }

    public function write(string $id, string $data): bool
    {
        $activity = time();

        $insert = $this->pdo->prepare(
            'INSERT INTO sessions (id, payload, last_activity)
             VALUES (:id, :payload, :activity)
             ' . SqlDialect::insertIgnore(['id'])
        );
        $insert->bindValue(':id', $id);
        $insert->bindValue(':payload', $data);
        $insert->bindValue(':activity', $activity, PDO::PARAM_INT);
        $insert->execute();

        $update = $this->pdo->prepare(
            'UPDATE sessions SET payload = :payload, last_activity = :activity WHERE id = :id'
        );
        $update->bindValue(':payload', $data);
        $update->bindValue(':activity', $activity, PDO::PARAM_INT);
        $update->bindValue(':id', $id);

        return $update->execute();
    }

    public function destroy(string $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE id = :id');
        $stmt->bindValue(':id', $id);

        return $stmt->execute();
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = $this->pdo->prepare('DELETE FROM sessions WHERE last_activity < :cutoff');
        $stmt->bindValue(':cutoff', $this->cutoff(), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount();
    }

    /**
     * Batas waktu aktivitas terakhir agar sesi dianggap masih berlaku.
     */
    public function cutoff(): int
    {
        return time() - $this->lifetime;
    }
}
