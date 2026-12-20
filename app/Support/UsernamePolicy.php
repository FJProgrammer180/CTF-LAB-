<?php

declare(strict_types=1);

namespace CyberLab\Support;

final class UsernamePolicy
{
    public const MIN_LENGTH = 3;
    public const MAX_LENGTH = 24;

    /** Nama yang dipakai sistem / berpotensi menyesatkan. */
    private const RESERVED = [
        'admin', 'administrator', 'root', 'system', 'sysadmin', 'cyberlab',
        'support', 'moderator', 'mod', 'staff', 'official', 'security',
        'null', 'undefined', 'anonymous', 'guest', 'api', 'www', 'mail',
    ];

    public static function validate(string $username): ?string
    {
        $length = mb_strlen($username);

        if ($length < self::MIN_LENGTH) {
            return sprintf('Username minimal %d karakter.', self::MIN_LENGTH);
        }

        if ($length > self::MAX_LENGTH) {
            return sprintf('Username maksimal %d karakter.', self::MAX_LENGTH);
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $username) !== 1) {
            return 'Username harus diawali huruf dan hanya boleh berisi huruf, angka, dan garis bawah.';
        }

        if (str_contains($username, '__')) {
            return 'Username tidak boleh memuat garis bawah ganda.';
        }

        if (str_ends_with($username, '_')) {
            return 'Username tidak boleh diakhiri garis bawah.';
        }

        if (in_array(mb_strtolower($username), self::RESERVED, true)) {
            return 'Username tersebut tidak tersedia.';
        }

        return null;
    }

    public static function normalize(string $username): string
    {
        return trim($username);
    }
}
