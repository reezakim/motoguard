<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Ingest\InvalidPacket;
use MotoGuard\Domain\Ingest\OsmandParser;
use MotoGuard\Domain\Ingest\Outlier;
use PHPUnit\Framework\TestCase;

final class OsmandParserTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-12-09 08:00:00', new \DateTimeZone('UTC'));
    }

    public function testQueryFormatKnotsToKmh(): void
    {
        $p = OsmandParser::parse([
            'id' => 'sim-01', 'lat' => '-6.9218', 'lon' => '107.607', 'timestamp' => '1796803190',
            'speed' => '10', 'bearing' => '370.4', 'accuracy' => '4.6', 'batt' => '87', 'charge' => 'true',
            'ignition' => 'true', 'scenario' => 'ngebut', 'altitude' => '700.5',
        ], $this->now);
        self::assertSame('sim-01', $p->deviceId);
        self::assertSame(19, $p->speedKmh); // 10 knot × 1,852 = 18,52
        self::assertSame(10, $p->heading);
        self::assertSame(5, $p->accuracyM);
        self::assertSame(87, $p->battery);
        self::assertTrue($p->charging);
        self::assertTrue($p->ignition);
        self::assertSame('2026-12-09 07:59:50', $p->recordedAt->format('Y-m-d H:i:s'));
        self::assertSame(['scenario' => 'ngebut', 'altitude' => 700.5, 'ignition' => true], $p->attrs);
    }

    public function testTimestampVariants(): void
    {
        $ms = OsmandParser::time('1796803190123', $this->now);
        self::assertSame('2026-12-09 07:59:50.123', $ms?->format('Y-m-d H:i:s.v'));
        self::assertSame('2026-12-09 07:59:50', OsmandParser::time('2026-12-09T14:59:50+07:00', $this->now)?->format('Y-m-d H:i:s'));
        self::assertSame($this->now, OsmandParser::time(null, $this->now));
        self::assertNull(OsmandParser::time('bukan-waktu', $this->now));
    }

    public function testJsonFormatMetersPerSecond(): void
    {
        $p = OsmandParser::parse([
            'device_id' => 'hp-asep',
            'location' => [
                'timestamp' => '2026-12-09T07:59:58.500Z',
                'coords' => ['latitude' => -6.9025, 'longitude' => 107.6187, 'speed' => 10, 'heading' => 90, 'accuracy' => 5, 'altitude' => 720],
                'battery' => ['level' => 0.64, 'is_charging' => false],
                'is_moving' => true,
            ],
        ], $this->now);
        self::assertSame('hp-asep', $p->deviceId);
        self::assertSame(36, $p->speedKmh);
        self::assertSame(64, $p->battery);
        self::assertFalse($p->charging);
        self::assertSame('2026-12-09 07:59:58.500', $p->recordedAt->format('Y-m-d H:i:s.v'));
        self::assertSame(['altitude' => 720, 'is_moving' => true], $p->attrs);
    }

    public function testValidationErrors(): void
    {
        try {
            OsmandParser::parse(['id' => '', 'lat' => '95', 'lon' => 'x', 'timestamp' => (string) ($this->now->getTimestamp() + 600)], $this->now);
            self::fail('harus invalid');
        } catch (InvalidPacket $e) {
            self::assertSame(['id', 'lat', 'lon', 'timestamp'], array_keys($e->fields));
        }
    }

    public function testNegativeSpeedClampedToZero(): void
    {
        $p = OsmandParser::parse(['id' => 'a', 'lat' => '0', 'lon' => '0', 'speed' => '-1'], $this->now);
        self::assertSame(0, $p->speedKmh);
    }

    public function testOutlierDetection(): void
    {
        $t0 = $this->now->modify('-2 seconds');
        $near = OsmandParser::parse(['id' => 'a', 'lat' => '-6.9218', 'lon' => '107.6075'], $this->now);
        $far = OsmandParser::parse(['id' => 'a', 'lat' => '-6.9025', 'lon' => '107.6187'], $this->now);
        self::assertFalse(Outlier::isOutlier(-6.9218, 107.6070, $t0, $near)); // 55 m
        self::assertTrue(Outlier::isOutlier(-6.9218, 107.6070, $t0, $far));   // 2,5 km dalam 2 dtk
        self::assertFalse(Outlier::isOutlier(-6.9218, 107.6070, $this->now->modify('-10 minutes'), $far));
    }
}
