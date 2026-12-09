<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit\Rules;

use MotoGuard\Domain\RiskLabels;
use MotoGuard\Rules\RiskScore;
use PHPUnit\Framework\TestCase;

final class RiskScoreTest extends TestCase
{
    public function testCleanReturnHasNoPoints(): void
    {
        self::assertSame([], RiskScore::eventsForReturn(0, 0.0, [], 'lunas'));
    }

    public function testLateLongReplacesLate(): void
    {
        $kinds = array_column(RiskScore::eventsForReturn(30, 0.0, [], 'lunas'), 'kind');
        self::assertSame(['telat_lama'], $kinds);
        self::assertSame(['telat'], array_column(RiskScore::eventsForReturn(3, 0.0, [], 'lunas'), 'kind'));
    }

    public function testEachAlertTypeCountsOncePerRental(): void
    {
        $ev = RiskScore::eventsForReturn(0, 12.5, ['overspeed' => 4, 'geofence_exit' => 2, 'battery_cut' => 1, 'signal_back' => 3], 'belum');
        self::assertSame(['luar_zona', 'ngebut', 'aki_dicabut', 'bayar_kurang'], array_column($ev, 'kind'));
        self::assertSame(15 + 5 + 30 + 10, array_sum(array_column($ev, 'points')));
    }

    public function testZoneByAlertOnlyStillCounts(): void
    {
        self::assertSame(['luar_zona'], array_column(RiskScore::eventsForReturn(0, 0.0, ['geofence_exit' => 1], 'lunas'), 'kind'));
    }

    public function testBlacklistThreshold(): void
    {
        self::assertFalse(RiskScore::suggestBlacklist(RiskScore::BLACKLIST_THRESHOLD - 1));
        self::assertTrue(RiskScore::suggestBlacklist(RiskScore::BLACKLIST_THRESHOLD));
    }

    public function testEveryKindHasALabel(): void
    {
        foreach (array_keys(RiskScore::POINTS) as $kind) {
            self::assertArrayHasKey($kind, RiskLabels::LABELS, $kind);
        }
    }
}
