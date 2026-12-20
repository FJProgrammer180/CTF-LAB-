<?php

declare(strict_types=1);

namespace CyberLab\Support;

use Throwable;

/**
 * Logger berkas sederhana dengan level.
 *
 * Catatan keamanan: pemanggil tidak boleh mengirim password, hash password,
 * token CSRF, atau isi cookie sesi ke logger.
 */
final class Logger
{
    /** @var array<string,int> */
    private const LEVELS = [
        'debug'   => 100,
        'info'    => 200,
        'warning' => 300,
        'error'   => 400,
        'critical' => 500,
    ];

    private static ?string $path = null;

    public static function path(): string
    {
        if (self::$path === null) {
            $configured = Env::get('LOG_PATH', 'storage/logs/app.log') ?? 'storage/logs/app.log';
            self::$path = str_starts_with($configured, '/')
                ? $configured
                : CL_ROOT . '/' . ltrim($configured, '/');
        }

        return self::$path;
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        $level     = strtolower($level);
        $threshold = self::LEVELS[strtolower(Env::get('LOG_LEVEL', 'warning') ?? 'warning')] ?? 300;

        if ((self::LEVELS[$level] ?? 300) < $threshold) {
            return;
        }

        $line = sprintf(
            "[%s] %s.%s %s %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            self::requestId(),
            $message,
            $context === [] ? '' : json_encode(self::redact($context), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        $dir = dirname(self::path());
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }

        @file_put_contents(self::path(), $line, FILE_APPEND | LOCK_EX);

        if ($level === 'critical' || $level === 'error') {
            error_log('[cyberlab] ' . trim($line));
        }
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function debug(string $message, array $context = []): void
    {
        self::log('debug', $message, $context);
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    /**
     * @param array<string,mixed> $context
     */
    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    public static function exception(Throwable $e, string $context = ''): void
    {
        self::error(($context !== '' ? $context . ': ' : '') . $e->getMessage(), [
            'type'  => $e::class,
            'file'  => $e->getFile() . ':' . $e->getLine(),
            'trace' => explode("\n", $e->getTraceAsString())[0] ?? '',
        ]);
    }

    /**
     * Menghapus data sensitif sebelum ditulis ke log.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    private static function redact(array $context): array
    {
        $blocked = ['password', 'password_hash', 'pass', 'passwd', 'secret', 'token', 'csrf', '_csrf', 'cookie', 'authorization'];

        foreach ($context as $key => $value) {
            if (is_array($value)) {
                $context[$key] = self::redact($value);
                continue;
            }

            foreach ($blocked as $needle) {
                if (stripos((string) $key, $needle) !== false) {
                    $context[$key] = '[REDACTED]';
                    continue 2;
                }
            }
        }

        return $context;
    }

    private static function requestId(): string
    {
        static $id = null;

        if ($id === null) {
            $id = substr(bin2hex(random_bytes(4)), 0, 8);
        }

        return $id;
    }
}
