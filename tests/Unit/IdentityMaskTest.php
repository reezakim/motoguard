<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Support\Seeder;
use PHPUnit\Framework\TestCase;

final class IdentityMaskTest extends TestCase
{
    private const KEY = '00112233445566778899aabbccddeeff00112233445566778899aabbccddeeff';

    public function testNikMaskHidesMiddle(): void
    {
        self::assertSame('3273********0001', Nik::mask('3273 0114 0390 0001'));
    }

    public function testNikHmacStableAndKeyed(): void
    {
        $a = Nik::hmac('3273011403900001', self::KEY);
        self::assertSame($a, Nik::hmac('3273-0114-0390-0001', self::KEY));
        self::assertNotSame($a, Nik::hmac('3273011403900001', str_repeat('ab', 32)));
        self::assertSame(64, strlen($a));
    }

    public function testPhoneNormalizeAndMask(): void
    {
        self::assertSame('6281221340001', Phone::normalize('0812-2134-0001'));
        self::assertSame(Phone::hmac('+62 812 2134 0001', self::KEY), Phone::hmac('081221340001', self::KEY));
        self::assertSame('0812****0001', Phone::mask('+6281221340001'));
    }

    public function testSyntheticNikEncodesBirthDate(): void
    {
        self::assertSame('3273011403900001', Seeder::syntheticNik('01', '1990-03-14', 'L', 1));
        self::assertSame('3273056207950002', Seeder::syntheticNik('05', '1995-07-22', 'P', 2));
    }
}
