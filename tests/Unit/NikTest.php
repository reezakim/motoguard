<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Domain\Nik;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NikTest extends TestCase
{
    private static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-09');
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: string|null}> */
    public static function cases(): array
    {
        return [
            'valid laki-laki' => ['3273011403900001', '1990-03-14', 'L', true, null],
            'valid perempuan +40' => ['3273056207950002', '1995-07-22', 'P', true, null],
            'valid lahir 2000-an' => ['3273084901060004', '2006-01-09', 'P', true, null],
            '15 digit' => ['327301140390001', '1990-03-14', 'L', false, 'panjang'],
            '17 digit' => ['32730114039000011', '1990-03-14', 'L', false, 'panjang'],
            'provinsi 99' => ['9973011403900001', '1990-03-14', 'L', false, 'provinsi'],
            'tanggal 31/02' => ['3273013102900001', '1990-02-28', 'L', false, 'tanggal'],
            'tanggal lahir beda: peringatan' => ['3273011403900001', '1990-03-15', 'L', true, 'cocok_lahir'],
            'perempuan diisi laki-laki: peringatan' => ['3273056207950002', '1995-07-22', 'L', true, 'gender'],
            'laki-laki diisi perempuan: peringatan' => ['3273011403900001', '1990-03-14', 'P', true, 'gender'],
            'spasi & strip diabaikan' => ['3273-0114-0390-0001', '1990-03-14', 'L', true, null],
        ];
    }

    #[DataProvider('cases')]
    public function testCheck(string $nik, string $birth, string $gender, bool $valid, ?string $failedKey): void
    {
        $r = Nik::check($nik, $birth, $gender, self::today());
        self::assertSame($valid, $r['valid'], json_encode($r['checks'], JSON_UNESCAPED_UNICODE) ?: '');
        if ($failedKey !== null) {
            $failed = array_column(array_filter($r['checks'], static fn(array $c): bool => !$c['ok']), 'key');
            self::assertContains($failedKey, $failed);
        }
    }

    public function testYearMismatchIsWarningNotRejection(): void
    {
        // NIK asli berkode tahun 06, KTP tertulis lahir 2008: disimpan, tapi ditandai untuk cek manual.
        $r = Nik::check('3273011406060008', '2008-06-14', 'L', self::today());
        self::assertTrue($r['valid']);
        $warn = array_values(array_filter($r['checks'], static fn(array $c): bool => isset($c['warn'])));
        self::assertSame(['cocok_lahir'], array_column($warn, 'key'));
        self::assertStringContainsString('14-06-2006', $warn[0]['message']);
        self::assertStringContainsString('cocokkan dengan KTP fisik', $warn[0]['message']);
    }

    public function testFifteenDigitMessageIsHelpful(): void
    {
        self::assertSame('NIK harus 16 digit, sekarang 15.', Nik::check('327301140390001', null, null, self::today())['checks'][0]['message']);
    }

    public function testFemaleDecoding(): void
    {
        $b = Nik::birthFromNik('3273056207950002', self::today());
        self::assertNotNull($b);
        self::assertSame(['1995-07-22', 'P'], [$b['date']->format('Y-m-d'), $b['gender']]);
    }

    public function testMaskNeverRevealsMiddle(): void
    {
        self::assertSame('3273********0001', Nik::mask('3273011403900001'));
    }
}
