<?php

declare(strict_types=1);

namespace CyberLab\Support;

use RuntimeException;

/**
 * Renderer view PHP polos (tanpa template engine eksternal).
 *
 * Semua output di view WAJIB melewati e()/e_json() agar tidak terjadi XSS.
 */
final class View
{
    private static ?string $layout = 'layout';

    private static string $path = CL_APP . '/Views';

    public static function setLayout(?string $layout): void
    {
        self::$layout = $layout;
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function render(string $template, array $data = []): void
    {
        $content = self::capture($template, $data);

        if (self::$layout === null) {
            echo $content;

            return;
        }

        echo self::capture(self::$layout, array_merge($data, ['content' => $content]));
    }

    /**
     * @param array<string,mixed> $data
     */
    public static function capture(string $template, array $data = []): string
    {
        $file = self::$path . '/' . str_replace('.', '/', $template) . '.php';

        if (!is_file($file)) {
            throw new RuntimeException('View tidak ditemukan: ' . $template);
        }

        extract($data, EXTR_SKIP);

        ob_start();

        try {
            require $file;
        } catch (\Throwable $e) {
            ob_end_clean();

            throw $e;
        }

        return (string) ob_get_clean();
    }
}
