<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Availability;
use PHPUnit\Framework\TestCase;

final class AvailabilityTest extends TestCase
{
    private static function t(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    /** @return array{status: string, start_at: \DateTimeImmutable, end_at: \DateTimeImmutable} */
    private static function r(string $status, string $a, string $b): array
    {
        return ['status' => $status, 'start_at' => self::t($a), 'end_at' => self::t($b)];
    }

    public function testBackToBackIsNotConflict(): void
    {
        $now = self::t('2026-12-01 00:00');
        $old = [self::r('dipesan', '2026-12-10 08:00', '2026-12-11 08:00')];
        self::assertSame([], Availability::conflicts($old, self::t('2026-12-11 08:00'), self::t('2026-12-12 08:00'), $now));
        self::assertSame([], Availability::conflicts($old, self::t('2026-12-09 08:00'), self::t('2026-12-10 08:00'), $now));
    }

    public function testOverlapByOneMinuteConflicts(): void
    {
        $now = self::t('2026-12-01 00:00');
        $old = [self::r('aktif', '2026-12-10 08:00', '2026-12-11 08:00')];
        self::assertCount(1, Availability::conflicts($old, self::t('2026-12-11 07:59'), self::t('2026-12-12 08:00'), $now));
        self::assertCount(1, Availability::conflicts($old, self::t('2026-12-10 09:00'), self::t('2026-12-10 10:00'), $now), 'di dalam');
        self::assertCount(1, Availability::conflicts($old, self::t('2026-12-09 00:00'), self::t('2026-12-12 00:00'), $now), 'membungkus');
    }

    public function testCancelledAndFinishedDoNotCount(): void
    {
        $now = self::t('2026-12-01 00:00');
        $old = [self::r('batal', '2026-12-10 08:00', '2026-12-11 08:00'), self::r('selesai', '2026-12-10 08:00', '2026-12-11 08:00')];
        self::assertSame([], Availability::conflicts($old, self::t('2026-12-10 09:00'), self::t('2026-12-10 10:00'), $now));
    }

    public function testOverdueActiveBlocksUntilReturned(): void
    {
        $now = self::t('2026-12-12 12:00');
        $old = [self::r('aktif', '2026-12-10 08:00', '2026-12-11 08:00')];
        self::assertCount(1, Availability::conflicts($old, self::t('2026-12-12 10:00'), self::t('2026-12-13 10:00'), $now));
        self::assertCount(1, Availability::conflicts($old, self::t('2026-12-20 12:00'), self::t('2026-12-21 10:00'), $now));
        // Dipesan yang lewat jadwal tidak memblok selamanya.
        self::assertSame([], Availability::conflicts([self::r('dipesan', '2026-12-10 08:00', '2026-12-11 08:00')], self::t('2026-12-12 10:00'), self::t('2026-12-13 10:00'), $now));
    }

    public function testLocalWibConversion(): void
    {
        self::assertSame('2026-12-10 01:00', Availability::fromLocal('2026-12-10T08:00')?->format('Y-m-d H:i'));
        self::assertNull(Availability::fromLocal('2026-13-40T08:00'));
        self::assertSame('2026-12-10T08:00', Availability::toLocal(self::t('2026-12-10 01:00')));
    }
}
