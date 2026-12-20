<?php

declare(strict_types=1);

namespace CyberLab\Repositories;

use CyberLab\Support\Database;
use PDO;

/**
 * Akses data tabel `users` via prepared statement.
 */
class UserRepository
{
    protected PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, password_hash, role, is_active, created_at, updated_at, last_login_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Mencari akun berdasarkan username ATAU email (case-insensitive).
     *
     * @return array<string,mixed>|null
     */
    public function findByLogin(string $login): ?array
    {
        // Parameter bernama tidak boleh diulang saat emulasi prepare dimatikan,
        // jadi gunakan dua placeholder berbeda untuk nilai yang sama.
        $stmt = $this->pdo->prepare(
            'SELECT id, username, email, password_hash, role, is_active, created_at, updated_at, last_login_at
             FROM users WHERE username = :login_username OR email = :login_email LIMIT 1'
        );
        $stmt->execute([':login_username' => $login, ':login_email' => $login]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, username, email, role, is_active FROM users WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function emailExists(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);

        return $stmt->fetchColumn() !== false;
    }

    public function usernameExists(string $username): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $username]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array{username:string,email:string,password_hash:string,role?:string,is_active?:int} $data
     */
    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, email, password_hash, role, is_active)
             VALUES (:username, :email, :password_hash, :role, :is_active)'
        );

        $stmt->execute([
            ':username'      => $data['username'],
            ':email'         => $data['email'],
            ':password_hash' => $data['password_hash'],
            ':role'          => $data['role'] ?? 'user',
            ':is_active'     => $data['is_active'] ?? 1,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function touchLastLogin(int $userId): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $userId]);
    }

    public function updatePasswordHash(int $userId, string $hash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([':hash' => $hash, ':id' => $userId]);
    }

    public function setActive(int $userId, bool $active): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $userId]);
    }

    public function setRole(int $userId, string $role): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $stmt->execute([':role' => $role, ':id' => $userId]);
    }

    public function countAdmins(): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1");

        return (int) $stmt->fetchColumn();
    }

    public function countAll(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    }

    /**
     * Daftar akun untuk panel admin (dengan pencarian opsional).
     *
     * @return array{items:array<int,array<string,mixed>>,total:int}
     */
    public function paginate(int $page = 1, int $perPage = 20, string $search = ''): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset  = ($page - 1) * $perPage;

        $where  = '';
        $params = [];

        if ($search !== '') {
            // Dua placeholder terpisah: parameter bernama tidak boleh diulang
            // ketika PDO::ATTR_EMULATE_PREPARES dimatikan.
            $where = 'WHERE u.username LIKE :search_username OR u.email LIKE :search_email';
            $params[':search_username'] = '%' . $search . '%';
            $params[':search_email']    = '%' . $search . '%';
        }

        $totalStmt = $this->pdo->prepare('SELECT COUNT(*) FROM users u ' . $where);
        $totalStmt->execute($params);
        $total = (int) $totalStmt->fetchColumn();

        $sql = 'SELECT u.id, u.username, u.email, u.role, u.is_active, u.created_at, u.last_login_at,
                       p.display_name, pr.total_points, pr.total_xp, pr.current_level, pr.challenges_solved
                FROM users u
                LEFT JOIN user_profiles p ON p.user_id = u.id
                LEFT JOIN user_progress pr ON pr.user_id = u.id
                ' . $where . '
                ORDER BY u.id ASC
                LIMIT :limit OFFSET :offset';

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }
}
