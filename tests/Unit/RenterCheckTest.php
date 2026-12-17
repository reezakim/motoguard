<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Nik;
use MotoGuard\Domain\RenterCheck;
use PHPUnit\Framework\TestCase;

final class RenterCheckTest extends TestCase
{
    private const KEY = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    /** Spasi atau tanda baca tidak boleh meloloskan NIK yang sama. */
    public function testSameNikHasSameHmacRegardlessOfFormatting(): void
    {
        self::assertSame(Nik::hmac('3273011403900001', self::KEY), Nik::hmac('3273 0114-0390 0001', self::KEY));
        self::assertNotSame(Nik::hmac('3273011403900001', self::KEY), Nik::hmac('3273011403900002', self::KEY));
    }

    public function testDuplicateNikIsRejectedButDuplicatePhoneOnlyNeedsManualCheck(): void
    {
        $valid = ['valid' => true, 'checks' => []];
        $match = ['code' => 'PNY-001', 'name' => 'Penyewa Uji', 'blacklisted' => false];

        self::assertSame(RenterCheck::DITOLAK, RenterCheck::evaluate($valid, true, [$match + ['same_nik' => true, 'same_phone' => false]])['result']);
        self::assertSame(RenterCheck::CEK_MANUAL, RenterCheck::evaluate($valid, true, [$match + ['same_nik' => false, 'same_phone' => true]])['result']);
        self::assertSame(RenterCheck::LOLOS, RenterCheck::evaluate($valid, true, [])['result']);
    }
}
