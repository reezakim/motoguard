<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Geo;
use MotoGuard\Sim\Bike;
use MotoGuard\Sim\Route;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class BikeTest extends TestCase
{
    private const DT = 0.5;

    private static function straight(float $km = 5): Route
    {
        [$lat, $lng] = Geo::offset(-6.9, 107.6, $km * 1000, 90);

        return Route::straight('lurus', -6.9, 107.6, $lat, $lng);
    }

    /** Rute L: 1 km ke timur lalu belok 90° ke utara 1 km. */
    private static function lShape(): Route
    {
        $corner = Geo::offset(-6.9, 107.6, 1000, 90);
        $end = Geo::offset($corner[0], $corner[1], 1000, 0);

        return new Route('L', [[-6.9, 107.6], $corner, $end]);
    }

    private static function bike(Route $route, int $seed = 7): Bike
    {
        $b = new Bike(1, 'sim-01', $route, new Randomizer(new Mt19937($seed)));
        $b->rented = true;
        $b->startLoop();

        return $b;
    }

    public function testSpeedWithinLimitsAndAccelerationBounded(): void
    {
        foreach ([1, 2, 3] as $seed) {
            $b = self::bike(self::straight(), $seed);
            $prev = 0.0;
            for ($i = 0; $i < 1200; ++$i) {
                $b->tick(self::DT);
                self::assertLessThanOrEqual(50.0 + 1e-9, $b->speed);
                self::assertLessThanOrEqual(Bike::ACCEL * self::DT + 1e-9, $b->speed - $prev, 'akselerasi ≤ 8 km/j/dtk');
                $prev = $b->speed;
            }
        }
    }

    public function testStopsAtRedLightsRoughlyEveryKilometer(): void
    {
        $b = self::bike(self::straight(10));
        $stops = 0;
        $wasMoving = false;
        for ($i = 0; $i < 3600; ++$i) {
            $b->tick(self::DT);
            if ($wasMoving && $b->speed === 0.0) {
                ++$stops;
            }
            $wasMoving = $b->speed > 0;
        }
        self::assertGreaterThanOrEqual(3, $stops);
    }

    public function testSlowsDownAtCorner(): void
    {
        $corner = self::lShape()->line[1];
        foreach ([1, 2, 3, 4] as $seed) {
            $b = self::bike(self::lShape(), $seed);
            $passed = false;
            for ($i = 0; $i < 2000 && !$passed; ++$i) {
                $b->tick(self::DT);
                if (Geo::haversine($b->lat, $b->lng, $corner[0], $corner[1]) < 8) {
                    self::assertLessThanOrEqual(Bike::CORNER_KMH + 0.01, $b->speed, "seed {$seed}");
                    $passed = true;
                }
            }
            self::assertTrue($passed, 'motor melewati tikungan');
        }
    }

    public function testEngineCutStopsWithinFiveSecondsAndStays(): void
    {
        $b = self::bike(self::straight());
        $b->speedUp(120, 45, 45);
        for ($i = 0; $i < 30; ++$i) {
            $b->tick(self::DT);
        }
        self::assertGreaterThan(40, $b->speed);
        $b->cutEngine();
        for ($i = 0; $i < 11; ++$i) { // 5,5 dtk
            $b->tick(self::DT);
        }
        self::assertSame(0.0, $b->speed);
        self::assertFalse($b->ignition());
        [$lat, $lng] = [$b->lat, $b->lng];
        for ($i = 0; $i < 120; ++$i) {
            $b->tick(self::DT);
        }
        self::assertSame(0.0, $b->speed);
        self::assertSame([$lat, $lng], [$b->lat, $b->lng]);

        $b->restoreEngine();
        for ($i = 0; $i < 60; ++$i) {
            $b->tick(self::DT);
        }
        self::assertGreaterThan(0.0, $b->speed + Geo::haversine($lat, $lng, $b->lat, $b->lng));
    }

    public function testNearestDistanceOnRoute(): void
    {
        $r = self::lShape();
        $p = $r->at(1500);
        [$lat, $lng] = Geo::offset($p['lat'], $p['lng'], 20, 90); // 20 m di samping rute
        self::assertEqualsWithDelta(1500, $r->nearestDistance($lat, $lng), 2);
    }

    public function testParkedBikeIsStillAndIgnitionOff(): void
    {
        $b = new Bike(2, 'sim-02', self::straight(), new Randomizer(new Mt19937(1)));
        $b->tick(30);
        self::assertSame('park', $b->mode());
        self::assertSame(0.0, $b->speed);
        self::assertFalse($b->ignition());
        self::assertFalse($b->isActive());
    }

    public function testPacketUsesKnotsAndJitterWithinThreeMeters(): void
    {
        $b = self::bike(self::straight());
        $b->speedUp(60, 37.04, 37.04);
        for ($i = 0; $i < 20; ++$i) {
            $b->tick(self::DT);
        }
        $p = $b->packet(new \DateTimeImmutable('2026-12-09 08:00:00.250', new \DateTimeZone('UTC')));
        self::assertNotNull($p);
        self::assertSame('20.00', $p['speed']); // 37,04 km/j = 20 knot
        self::assertSame('1796803200250', $p['timestamp']);
        self::assertLessThanOrEqual(3.5, Geo::haversine($b->lat, $b->lng, (float) $p['lat'], (float) $p['lon']));
        self::assertSame('true', $p['ignition']);
        self::assertSame('true', $p['charge']);
    }

    public function testPowerCutSendsOneFinalPacketThenSilent(): void
    {
        $b = self::bike(self::straight());
        $b->cutPowerIn(2);
        $b->tick(1);
        self::assertNotNull($b->packet(new \DateTimeImmutable()));
        $b->tick(1.5);
        $final = $b->packet(new \DateTimeImmutable());
        self::assertNotNull($final);
        self::assertSame('false', $final['charge']);
        self::assertLessThan(10, (int) $final['batt']);
        self::assertNull($b->packet(new \DateTimeImmutable()));

        $b->reappear();
        self::assertNotNull($b->packet(new \DateTimeImmutable()));
    }

    public function testRentalEndReturnsToGarageAndParks(): void
    {
        $loop = new Route('kecil', [Bike::GARAGE, Geo::offset(Bike::GARAGE[0], Bike::GARAGE[1], 300, 90), Bike::GARAGE]);
        $b = self::bike($loop);
        $b->tick(10);
        $b->rented = false;
        $b->finishAndPark();
        for ($i = 0; $i < 600 && $b->mode() !== 'park'; ++$i) {
            $b->tick(self::DT);
        }
        self::assertSame('park', $b->mode());
        self::assertLessThan(10, Geo::haversine($b->lat, $b->lng, Bike::GARAGE[0], Bike::GARAGE[1]));
    }
}
