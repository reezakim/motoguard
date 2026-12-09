<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit\Rules;

use MotoGuard\Rules\Escalation;
use MotoGuard\Rules\SignalLost;
use MotoGuard\Rules\TheftPattern;
use PHPUnit\Framework\TestCase;

final class TimeRulesTest extends TestCase
{
    public function testSignalLostAfterThreshold(): void
    {
        $now = new \DateTimeImmutable('2026-12-09 10:00:00');
        self::assertFalse(SignalLost::isLost($now->modify('-60 seconds'), $now, 60));
        self::assertTrue(SignalLost::isLost($now->modify('-61 seconds'), $now, 60));
        self::assertFalse(SignalLost::isLost(null, $now, 60), 'belum pernah kirim ≠ hilang');
    }

    public function testEscalationRaisesSeverityOnceAfterTenMinutes(): void
    {
        $now = new \DateTimeImmutable('2026-12-09 10:00:00');
        self::assertSame('bahaya', Escalation::raise('peringatan'));
        self::assertSame('kritis', Escalation::raise('kritis'));
        self::assertFalse(Escalation::due('bahaya', 1, null, $now->modify('-599 seconds'), $now, 600));
        self::assertTrue(Escalation::due('bahaya', 1, null, $now->modify('-600 seconds'), $now, 600));
        self::assertFalse(Escalation::due('bahaya', 2, null, $now->modify('-1 hour'), $now, 600), 'sudah level 2');
        self::assertFalse(Escalation::due('bahaya', 1, $now, $now->modify('-1 hour'), $now, 600), 'sudah di-ack');
        self::assertFalse(Escalation::due('info', 1, null, $now->modify('-1 hour'), $now, 600));
    }

    public function testTheftPattern(): void
    {
        $now = new \DateTimeImmutable('2026-12-09 10:00:00');
        self::assertTrue(TheftPattern::dueSoon($now->modify('+2 hours'), $now));
        self::assertFalse(TheftPattern::dueSoon($now->modify('+2 hours 1 minute'), $now));
        self::assertTrue(TheftPattern::movingAway(1200.0, 1600.0));
        self::assertFalse(TheftPattern::movingAway(1200.0, 1400.0));
        self::assertTrue(TheftPattern::matches(true, true, false, true, false));
        self::assertTrue(TheftPattern::matches(true, false, true, false, true), 'aki dicabut menggantikan jatuh tempo');
        self::assertFalse(TheftPattern::matches(false, true, true, true, true), 'tanpa sinyal hilang bukan pelarian');
        self::assertFalse(TheftPattern::matches(true, false, false, true, true), 'di zona & tidak menjauh');
        self::assertFalse(TheftPattern::matches(true, true, true, false, false), 'jatuh tempo masih jauh');
    }
}
