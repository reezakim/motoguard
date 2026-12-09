<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Fees;
use PHPUnit\Framework\TestCase;

final class FeesTest extends TestCase
{
    private static function t(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    public function testDaysRoundUp(): void
    {
        self::assertSame(1, Fees::days(self::t('2026-12-01 08:00'), self::t('2026-12-01 10:00')));
        self::assertSame(1, Fees::days(self::t('2026-12-01 08:00'), self::t('2026-12-02 08:00')));
        self::assertSame(2, Fees::days(self::t('2026-12-01 08:00'), self::t('2026-12-02 08:01')));
        self::assertSame(300000, Fees::base(self::t('2026-12-01 08:00'), self::t('2026-12-03 09:00'), 100000));
    }

    public function testZoneFeeR4(): void
    {
        self::assertSame(65000, Fees::zone(195));
        self::assertSame(5000, Fees::zone(1));
        self::assertSame(5000, Fees::zone(15));
        self::assertSame(10000, Fees::zone(15.01));
        self::assertSame(0, Fees::zone(0));
        self::assertSame(20000, Fees::zone(60));
    }

    public function testLateFee(): void
    {
        $due = self::t('2026-12-02 08:00');
        self::assertSame(0, Fees::late($due, self::t('2026-12-02 08:00'), 120000));
        self::assertSame(5000, Fees::late($due, self::t('2026-12-02 08:01'), 120000));
        self::assertSame(15000, Fees::late($due, self::t('2026-12-02 10:30'), 120000));
        self::assertSame(3600, Fees::late($due, self::t('2026-12-02 08:30'), 85000), '3.541,67 → 3.600');
    }
}
