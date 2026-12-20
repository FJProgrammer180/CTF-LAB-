<?php

declare(strict_types=1);

namespace CyberLab\Tests;

use RuntimeException;

/**
 * Exception untuk assertion yang gagal.
 */
final class AssertionFailed extends RuntimeException
{
}

/**
 * Kumpulan assertion minimal (tanpa PHPUnit, karena tidak ada akses Composer
 * di lingkungan target).
 */
final class TestCase
{
    public static int $assertions = 0;

    /**
     * @param mixed $actual
     */
    public static function assertTrue($actual, string $message = ''): void
    {
        self::$assertions++;

        if ($actual !== true) {
            throw new AssertionFailed($message !== '' ? $message : 'Diharapkan true, diperoleh ' . self::describe($actual));
        }
    }

    /**
     * @param mixed $actual
     */
    public static function assertFalse($actual, string $message = ''): void
    {
        self::$assertions++;

        if ($actual !== false) {
            throw new AssertionFailed($message !== '' ? $message : 'Diharapkan false');
        }
    }

    /**
     * @param mixed $expected
     * @param mixed $actual
     */
    public static function assertSame($expected, $actual, string $message = ''): void
    {
        self::$assertions++;

        if ($expected !== $actual) {
            throw new AssertionFailed(sprintf(
                '%s (diharapkan %s, diperoleh %s)',
                $message !== '' ? $message : 'Nilai tidak sama',
                self::describe($expected),
                self::describe($actual)
            ));
        }
    }

    /**
     * @param mixed $actual
     */
    public static function assertNull($actual, string $message = ''): void
    {
        self::$assertions++;

        if ($actual !== null) {
            throw new AssertionFailed($message !== '' ? $message : 'Diharapkan null, diperoleh ' . self::describe($actual));
        }
    }

    /**
     * @param mixed $actual
     */
    public static function assertNotNull($actual, string $message = ''): void
    {
        self::$assertions++;

        if ($actual === null) {
            throw new AssertionFailed($message !== '' ? $message : 'Diharapkan bukan null');
        }
    }

    public static function assertContains(string $needle, string $haystack, string $message = ''): void
    {
        self::$assertions++;

        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed(sprintf(
                '%s (tidak menemukan "%s" pada "%s")',
                $message !== '' ? $message : 'Substring tidak ditemukan',
                $needle,
                mb_substr($haystack, 0, 200)
            ));
        }
    }

    public static function assertNotContains(string $needle, string $haystack, string $message = ''): void
    {
        self::$assertions++;

        if (str_contains($haystack, $needle)) {
            throw new AssertionFailed(sprintf(
                '%s (secara tak terduga menemukan "%s")',
                $message !== '' ? $message : 'Substring seharusnya tidak ada',
                $needle
            ));
        }
    }

    /**
     * @param mixed $value
     */
    public static function assertGreaterThan(int $minimum, $value, string $message = ''): void
    {
        self::$assertions++;

        if (!is_numeric($value) || (float) $value <= $minimum) {
            throw new AssertionFailed(sprintf(
                '%s (%s harus > %d)',
                $message !== '' ? $message : 'Nilai terlalu kecil',
                self::describe($value),
                $minimum
            ));
        }
    }

    /**
     * @param class-string<\Throwable> $class
     * @return \Throwable
     */
    public static function assertThrows(string $class, callable $callback, string $message = ''): \Throwable
    {
        self::$assertions++;

        try {
            $callback();
        } catch (\Throwable $e) {
            if (!$e instanceof $class) {
                throw new AssertionFailed(sprintf(
                    '%s (exception %s bukan %s)',
                    $message !== '' ? $message : 'Tipe exception tidak sesuai',
                    $e::class,
                    $class
                ));
            }

            return $e;
        }

        throw new AssertionFailed($message !== '' ? $message : 'Tidak ada exception yang dilempar');
    }

    /**
     * @param mixed $value
     */
    private static function describe($value): string
    {
        if (is_string($value)) {
            return '"' . mb_substr($value, 0, 120) . '"';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value === null) {
            return 'null';
        }

        if (is_array($value)) {
            return 'array(' . count($value) . ')';
        }

        if (is_object($value)) {
            return $value::class;
        }

        return (string) $value;
    }
}
