<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit\Rules;

use MotoGuard\Rules\BatteryCut;
use MotoGuard\Rules\Geofence;
use MotoGuard\Rules\LiveState;
use MotoGuard\Rules\Overspeed;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    /** Kotak ±0,05° di sekitar Bandung. */
    private const BOX = ['type' => 'Polygon', 'coordinates' => [[[107.55, -6.95], [107.65, -6.95], [107.65, -6.85], [107.55, -6.85], [107.55, -6.95]]]];

    public function testGeofenceSequenceExitOnceThenReturn(): void
    {
        // Masuk → tepi luar 10 m (masih dianggap di dalam) → 2 km di luar → tetap di luar → kembali.
        $track = [[-6.90, 107.60], [-6.90, 107.65009], [-6.90, 107.668], [-6.90, 107.70], [-6.90, 107.64]];
        $in = true;
        $events = [];
        foreach ($track as [$lat, $lng]) {
            $r = Geofence::evaluate($in, $lat, $lng, self::BOX);
            $in = $r['in_zone'];
            $events[] = $r['event'];
        }
        self::assertSame([null, null, 'exit', null, 'return'], $events);
    }

    public function testOverspeedNeedsThreeConsecutivePacketsAndAlertsOnce(): void
    {
        $now = new \DateTimeImmutable('2026-12-09 10:00:00');
        $count = 0;
        $alerts = [];
        foreach ([80, 85, 60, 80, 82, 90, 95, 88] as $speed) {
            $o = Overspeed::next($count, $speed, 70, null, $now);
            $count = $o['count'];
            $alerts[] = $o['alert'] ? 'A' : ($o['active'] ? 'a' : '.');
        }
        // 80,85 (2) → 60 reset → 80,82 → 90 = paket ke-3 → alert sekali → tetap aktif.
        self::assertSame('.....Aaa', implode('', $alerts));
    }

    public function testOverspeedDebounce(): void
    {
        $now = new \DateTimeImmutable('2026-12-09 10:00:00');
        self::assertFalse(Overspeed::next(2, 90, 70, $now->modify('-60 seconds'), $now)['alert']);
        self::assertTrue(Overspeed::next(2, 90, 70, $now->modify('-121 seconds'), $now)['alert']);
        self::assertSame(0, Overspeed::next(5, 70, 70, null, $now)['count'], 'tepat batas bukan ngebut');
    }

    public function testBatteryCut(): void
    {
        self::assertTrue(BatteryCut::detect(84, 12, false));
        self::assertFalse(BatteryCut::detect(84, 12, true), 'sedang mengisi');
        self::assertFalse(BatteryCut::detect(84, 70, false));
        self::assertFalse(BatteryCut::detect(null, 12, false));
    }

    public function testLiveStatePriority(): void
    {
        self::assertSame('mesin_mati_paksa', LiveState::derive(true, true, true, true, true, 'bergerak'));
        self::assertSame('luar_zona', LiveState::derive(false, false, true, true, true, 'bergerak'));
        self::assertSame('ngebut', LiveState::derive(false, false, false, true, true, 'bergerak'));
        self::assertSame('telat', LiveState::derive(false, false, false, false, true, 'parkir'));
        self::assertSame('parkir', LiveState::motion(0, false));
        self::assertSame('bergerak', LiveState::motion(0, true));
    }
}
