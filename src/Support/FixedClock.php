<?php

declare(strict_types=1);

namespace MotoGuard\Support;

final class FixedClock implements Clock
{
    private \DateTimeImmutable $now;

    public function __construct(string|\DateTimeImmutable $now = '2026-12-09 08:00:00')
    {
        $this->now = is_string($now) ? new \DateTimeImmutable($now, new \DateTimeZone('UTC')) : $now;
    }

    public function now(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(string $modifier): void
    {
        $this->now = $this->now->modify($modifier);
    }
}
