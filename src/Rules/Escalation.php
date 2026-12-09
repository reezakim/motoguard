<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/** R5 eskalasi: level 1 saat terjadi (petugas), level 2 setelah 10 mnt tanpa ack (pemilik) → severity naik satu. */
final class Escalation
{
    public const LEVELS = [1 => 'Petugas', 2 => 'Pemilik'];
    public const MAX_LEVEL = 2;
    private const ORDER = ['info', 'peringatan', 'bahaya', 'kritis'];

    public static function raise(string $severity): string
    {
        $i = array_search($severity, self::ORDER, true);

        return self::ORDER[min(count(self::ORDER) - 1, ($i === false ? 0 : $i) + 1)];
    }

    /** Alert terbuka level < 2 yang umurnya ≥ batas → perlu dieskalasi otomatis. Info tidak dieskalasi. */
    public static function due(string $severity, int $level, ?\DateTimeImmutable $ackAt, \DateTimeImmutable $createdAt, \DateTimeImmutable $now, int $afterSec): bool
    {
        return $ackAt === null && $severity !== 'info' && $level < self::MAX_LEVEL
            && $now->getTimestamp() - $createdAt->getTimestamp() >= $afterSec;
    }
}
