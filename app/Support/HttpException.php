<?php

declare(strict_types=1);

namespace CyberLab\Support;

use RuntimeException;

/**
 * Dilempar oleh redirect()/json_response() HANYA ketika konstanta CL_TESTING
 * aktif (test suite CLI). Pada runtime web, kedua fungsi tersebut mengirim
 * header lalu berhenti seperti biasa.
 *
 * Dengan cara ini alur otorisasi / CSRF dapat diuji tanpa mematikan proses.
 */
final class HttpException extends RuntimeException
{
    public int $status;

    /** @var array<string,mixed>|null */
    public ?array $payload;

    /**
     * @param array<string,mixed>|null $payload
     */
    public function __construct(int $status, ?array $payload = null, string $message = '')
    {
        $this->status  = $status;
        $this->payload = $payload;

        parent::__construct($message !== '' ? $message : 'HTTP ' . $status);
    }
}
