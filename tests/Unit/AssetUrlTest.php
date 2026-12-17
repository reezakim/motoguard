<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AssetUrlTest extends TestCase
{
    public function testAssetPathCarriesBuildVersionSoCdnCannotServeOldFiles(): void
    {
        $url = asset('/assets/js/app.js');

        self::assertMatchesRegularExpression('#^/assets/v-[0-9a-f]{8}/js/app\.js$#', $url);
        self::assertSame($url, asset('/assets/js/app.js'));
        // Impor relatif antar modul tetap di bawah versi yang sama.
        self::assertSame(dirname($url), dirname(asset('/assets/js/penyewa.js')));
        self::assertSame('https://contoh.test/x.js', asset('https://contoh.test/x.js'));
    }
}
