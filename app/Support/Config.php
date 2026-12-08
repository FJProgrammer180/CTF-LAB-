<?php

declare(strict_types=1);

namespace CyberLab\Support;

/**
 * Registry konfigurasi sederhana dengan notasi titik (dot notation).
 */
final class Config
{
    /** @var array<string,mixed> */
    private static array $items = [];

    private static bool $booted = false;

    /**
     * Memuat seluruh file konfigurasi di folder config/.
     */
    public static function boot(string $configDir): void
    {
        if (self::$booted) {
            return;
        }

        foreach (glob($configDir . '/*.php') ?: [] as $file) {
            $key      = basename($file, '.php');
            $contents = require $file;

            if (is_array($contents)) {
                self::$items[$key] = $contents;
            }
        }

        self::$booted = true;
    }

    /**
     * Menimpa nilai konfigurasi saat runtime (dipakai test suite).
     *
     * @param mixed $value
     */
    public static function set(string $key, $value): void
    {
        $segments = explode('.', $key);
        $ref      = &self::$items;

        foreach ($segments as $index => $segment) {
            if ($index === count($segments) - 1) {
                $ref[$segment] = $value;
                return;
            }

            if (!isset($ref[$segment]) || !is_array($ref[$segment])) {
                $ref[$segment] = [];
            }

            $ref = &$ref[$segment];
        }
    }

    /**
     * @param mixed $default
     * @return mixed
     */
    public static function get(string $key, $default = null)
    {
        $segments = explode('.', $key);
        $value    = self::$items;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @return array<string,mixed>
     */
    public static function all(): array
    {
        return self::$items;
    }
}
