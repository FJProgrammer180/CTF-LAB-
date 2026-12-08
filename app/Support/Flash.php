<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Pesan & data sekali-tampil yang bertahan melewati redirect.
 *
 * Data ditulis ke "_flash_next" dan dipindahkan ke "_flash_current"
 * pada request berikutnya (lihat sweep()).
 */
final class Flash
{
    private const NEXT    = '_flash_next';
    private const CURRENT = '_flash_current';

    /**
     * @param mixed $value
     */
    public static function set(string $key, $value): void
    {
        SessionManager::start();

        if (!isset($_SESSION[self::NEXT]) || !is_array($_SESSION[self::NEXT])) {
            $_SESSION[self::NEXT] = [];
        }

        $_SESSION[self::NEXT][$key] = $value;
    }

    /**
     * @param mixed $value
     */
    public static function push(string $key, $value): void
    {
        SessionManager::start();

        $bucket = $_SESSION[self::NEXT][$key] ?? [];
        if (!is_array($bucket)) {
            $bucket = [];
        }
        $bucket[] = $value;

        self::set($key, $bucket);
    }

    public static function success(string $message): void
    {
        self::set('success', $message);
    }

    public static function error(string $message): void
    {
        self::set('error', $message);
    }

    public static function info(string $message): void
    {
        self::set('info', $message);
    }

    /**
     * Menyimpan error validasi per-field.
     *
     * @param array<string,string> $errors
     */
    public static function withErrors(array $errors): void
    {
        self::set('errors', $errors);
    }

    /**
     * Menyimpan kembali input form yang aman (tanpa password).
     *
     * @param array<string,mixed> $input
     */
    public static function withInput(array $input): void
    {
        foreach (['password', 'password_confirm', 'current_password', 'new_password', 'new_password_confirm', '_csrf'] as $blocked) {
            unset($input[$blocked]);
        }

        self::set('old', $input);
    }

    /**
     * Memindahkan flash "next" menjadi "current" (sekali pakai).
     */
    public static function sweep(): void
    {
        if (isset($_SESSION[self::NEXT]) && is_array($_SESSION[self::NEXT])) {
            $_SESSION[self::CURRENT] = $_SESSION[self::NEXT];
        }

        unset($_SESSION[self::NEXT]);
    }

    /**
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        $current = $_SESSION[self::CURRENT] ?? [];
        if (!is_array($current) || !array_key_exists($key, $current)) {
            return $default;
        }

        return $current[$key];
    }

    /**
     * @return array<string,string>
     */
    public static function errors(): array
    {
        $errors = self::get('errors', []);

        return is_array($errors) ? $errors : [];
    }

    /**
     * @return array<string,mixed>
     */
    public static function oldInput(): array
    {
        $old = self::get('old', []);

        return is_array($old) ? $old : [];
    }

    public static function successMessage(): ?string
    {
        $value = self::get('success');

        return is_string($value) ? $value : null;
    }

    public static function errorMessage(): ?string
    {
        $value = self::get('error');

        return is_string($value) ? $value : null;
    }

    public static function infoMessage(): ?string
    {
        $value = self::get('info');

        return is_string($value) ? $value : null;
    }

    /**
     * Menghapus seluruh data flash (dipakai setelah login/logout).
     */
    public static function clear(): void
    {
        unset($_SESSION[self::NEXT], $_SESSION[self::CURRENT]);
    }

    public static function keep(): void
    {
        // Data current tidak dihapus: dipakai bila ada render ulang.
    }
}
