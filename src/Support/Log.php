<?php

declare(strict_types=1);

namespace MotoGuard\Support;

/** Log JSON satu baris ke stdout/stderr. */
final class Log
{
    public static bool $muted = false;

    /** @param array<string, mixed> $ctx */
    public static function info(string $msg, array $ctx = []): void
    {
        self::write('info', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function warn(string $msg, array $ctx = []): void
    {
        self::write('warn', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    public static function error(string $msg, array $ctx = []): void
    {
        self::write('error', $msg, $ctx);
    }

    /** @param array<string, mixed> $ctx */
    private static function write(string $level, string $msg, array $ctx): void
    {
        if (self::$muted) {
            return;
        }
        $line = json_encode(
            ['ts' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => $level, 'msg' => $msg] + $ctx,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $stream = PHP_SAPI === 'cli' ? ($level === 'info' ? 'php://stdout' : 'php://stderr') : 'php://stderr';
        file_put_contents($stream, $line . "\n", FILE_APPEND);
    }
}
