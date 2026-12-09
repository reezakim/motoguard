<?php

declare(strict_types=1);

namespace MotoGuard\Support;

/** Sumber waktu (UTC). Domain & aturan memakai ini agar bisa di-fake di test. */
interface Clock
{
    public function now(): \DateTimeImmutable;
}
