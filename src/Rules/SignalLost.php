<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

/** R5: tidak ada paket lebih lama dari batas (demo 60 dtk, produksi 10 mnt). */
final class SignalLost
{
    public static function isLost(?\DateTimeImmutable $lastRecordedAt, \DateTimeImmutable $now, int $thresholdSec): bool
    {
        return $lastRecordedAt !== null && $now->getTimestamp() - $lastRecordedAt->getTimestamp() > $thresholdSec;
    }
}
