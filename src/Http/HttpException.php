<?php

declare(strict_types=1);

namespace MotoGuard\Http;

final class HttpException extends \RuntimeException
{
    /**
     * @param array<string, string> $fields
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message, $status);
    }

    public static function notFound(string $msg = 'Halaman/sumber tidak ditemukan'): self
    {
        return new self(404, 'NOT_FOUND', $msg);
    }

    /** @param list<string> $allow */
    public static function methodNotAllowed(array $allow): self
    {
        return new self(405, 'METHOD_NOT_ALLOWED', 'Metode tidak diizinkan', [], ['Allow' => implode(', ', $allow)]);
    }

    public static function unauthorized(string $msg = 'Perlu login'): self
    {
        return new self(401, 'UNAUTHORIZED', $msg);
    }

    public static function forbidden(string $msg = 'Akses ditolak'): self
    {
        return new self(403, 'FORBIDDEN', $msg);
    }

    /** @param array<string, string> $fields */
    public static function validation(array $fields, string $msg = 'Data tidak valid'): self
    {
        return new self(422, 'VALIDATION', $msg, $fields);
    }

    public static function conflict(string $msg): self
    {
        return new self(409, 'CONFLICT', $msg);
    }

    public static function tooManyRequests(int $retryAfter, string $msg = 'Terlalu banyak percobaan'): self
    {
        return new self(429, 'RATE_LIMITED', $msg, [], ['Retry-After' => (string) $retryAfter]);
    }
}
