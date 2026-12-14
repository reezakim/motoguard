<?php

declare(strict_types=1);

namespace MotoGuard\Http;

final class Request
{
    /** @var array<string, string> parameter rute */
    public array $params = [];

    /** @var array<string, mixed> atribut bebas dari middleware (mis. user) */
    public array $attrs = [];

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers kunci huruf kecil
     * @param array<string, string> $cookies
     * @param array<string, mixed> $files
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly string $ip = '127.0.0.1',
        public readonly string $rawBody = '',
        public readonly array $files = [],
    ) {}

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        $raw = (string) file_get_contents('php://input');
        $body = $_POST;
        if (str_contains($headers['content-type'] ?? '', 'application/json') && $raw !== '') {
            $decoded = json_decode($raw, true);
            $body = is_array($decoded) ? $decoded : [];
        }
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '' ? '/' : $path,
            $_GET,
            $body,
            $headers,
            array_map('strval', $_COOKIE),
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            $raw,
            $_FILES,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);

        return is_scalar($v) ? trim((string) $v) : $default;
    }

    public function param(string $key): string
    {
        return $this->params[$key] ?? '';
    }

    /** API/ingest atau klien minta JSON → error dibalas JSON. */
    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/')
            || str_starts_with($this->path, '/ingest/')
            || $this->path === '/healthz'
            || str_contains($this->header('accept') ?? '', 'application/json');
    }
}
