<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Kebijakan password & username yang ditegakkan di server.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    /** Batas aman bcrypt (72 byte) agar tidak terpotong diam-diam. */
    public const MAX_LENGTH = 72;

    /** Daftar password yang terlalu umum (dibandingkan case-insensitive). */
    private const COMMON = [
        'password', 'password1', 'password123', 'qwerty123', '12345678', '123456789',
        '1234567890', 'iloveyou', 'admin123', 'administrator', 'letmein123',
        'welcome123', 'cyberlab', 'cyberlab123', 'changeme', 'p@ssw0rd', 'password!',
        'qwertyuiop', 'abc123456', 'monkey123', 'dragon123', 'football1', 'baseball1',
    ];

    /**
     * Mengembalikan pesan kesalahan, atau null bila password diterima.
     *
     * @param string|null $username konteks opsional: password tidak boleh memuat username/email
     * @param string|null $email
     */
    public static function validate(string $password, ?string $username = null, ?string $email = null): ?string
    {
        $length = mb_strlen($password);

        if ($length < self::MIN_LENGTH) {
            return sprintf('Password minimal %d karakter.', self::MIN_LENGTH);
        }

        if (strlen($password) > self::MAX_LENGTH * 2 || $length > 128) {
            return 'Password terlalu panjang (maksimal 128 karakter).';
        }

        $classes = 0;
        $classes += preg_match('/[a-z]/', $password) === 1 ? 1 : 0;
        $classes += preg_match('/[A-Z]/', $password) === 1 ? 1 : 0;
        $classes += preg_match('/[0-9]/', $password) === 1 ? 1 : 0;
        $classes += preg_match('/[^A-Za-z0-9]/', $password) === 1 ? 1 : 0;

        if ($classes < 3) {
            return 'Password harus memuat minimal 3 dari 4 jenis karakter: huruf kecil, huruf besar, angka, dan simbol.';
        }

        $lower = mb_strtolower($password);

        if (in_array($lower, self::COMMON, true)) {
            return 'Password terlalu mudah ditebak. Gunakan kombinasi yang lebih unik.';
        }

        // Tolak pola berulang/berurutan sederhana.
        if (preg_match('/^(.)\1+$/', $password) === 1) {
            return 'Password tidak boleh berupa satu karakter yang diulang.';
        }

        foreach (['12345', 'qwerty', 'abcdef', 'password', 'cyberlab'] as $weak) {
            if (str_contains($lower, $weak)) {
                return 'Password tidak boleh memuat pola umum seperti "' . $weak . '".';
            }
        }

        if ($username !== null && $username !== '') {
            $needle = mb_strtolower($username);
            if (mb_strlen($needle) >= 4 && str_contains($lower, $needle)) {
                return 'Password tidak boleh memuat username Anda.';
            }
        }

        if ($email !== null && $email !== '') {
            $local = mb_strtolower(explode('@', $email)[0]);
            if (mb_strlen($local) >= 4 && str_contains($lower, $local)) {
                return 'Password tidak boleh memuat bagian lokal alamat email Anda.';
            }
        }

        return null;
    }

    /**
     * Hash password dengan algoritma default PHP + biaya default.
     */
    public static function hash(string $password): string
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);

        if (!is_string($hash) || $hash === '') {
            throw new \RuntimeException('Gagal membuat hash password.');
        }

        return $hash;
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Apakah hash perlu di-upgrade mengikuti algoritma/biaya terbaru?
     */
    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}
