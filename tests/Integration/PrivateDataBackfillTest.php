<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Repo\RenterRepo;

/**
 * Uji command backfill PHP (`bin/backfill-private-data.php`):
 * - Dry-run tidak mengubah data.
 * - Backfill mengenkripsi data legacy ke `renter_private_data` dan memverifikasi round-trip.
 * - `--clear-legacy` mengosongkan kolom plaintext legacy; RenterRepo tetap membaca nama dari payload terenkripsi.
 * - Output tidak mengandung PII; tanpa DATA_ENCRYPTION_KEY gagal tertutup.
 */
final class PrivateDataBackfillTest extends DbTestCase
{
    public function testDryRunBackfillAndClearLegacyWithoutPiiInOutput(): void
    {
        self::pdo()->exec(
            "INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date, verification)
             VALUES ('PNY-001', 'Nama Legacy Rahasia', '" . str_repeat('1', 64) . "', '3273********0001',
                     '" . str_repeat('2', 64) . "', '0812****0001', 'L', '1990-05-05', 'lolos')",
        );

        $script = escapeshellarg(dirname(__DIR__, 2) . '/bin/backfill-private-data.php');
        $dbName = escapeshellarg(\MotoGuard\Support\Env::get('DB_TEST_NAME', 'motoguard_test') ?? 'motoguard_test');

        // 1. Dry-run tidak mengubah tabel.
        $outDry = [];
        $rcDry = 0;
        exec("php {$script} --dry-run --clear-legacy --db={$dbName} 2>&1", $outDry, $rcDry);
        self::assertSame(0, $rcDry, implode("\n", $outDry));
        self::assertStringNotContainsString('Nama Legacy Rahasia', implode("\n", $outDry));
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM renter_private_data')->fetchColumn());

        // 2. Jalankan backfill + clear legacy.
        $outExec = [];
        $rcExec = 0;
        exec("php {$script} --batch=10 --clear-legacy --db={$dbName} 2>&1", $outExec, $rcExec);
        self::assertSame(0, $rcExec, implode("\n", $outExec));
        self::assertStringContainsString('migrated=1 verified=1 cleared_legacy=1', implode("\n", $outExec));
        self::assertStringNotContainsString('Nama Legacy Rahasia', implode("\n", $outExec));

        // 3. Kolom legacy kosong, payload terenkripsi ada dan RenterRepo menghidrasi nama dengan benar.
        $legacy = self::pdo()->query('SELECT name, birth_date, gender FROM renters WHERE id = 1')->fetch();
        self::assertNull($legacy['name']);
        self::assertNull($legacy['birth_date']);
        self::assertNull($legacy['gender']);

        $hydrated = (new RenterRepo(self::pdo(), $this->app()->privateData()))->find(1);
        self::assertIsArray($hydrated);
        self::assertSame('Nama Legacy Rahasia', $hydrated['name']);
        self::assertSame('1990-05-05', $hydrated['birth_date']);
        self::assertSame('L', $hydrated['gender']);

        // 4. Idempotent saat dijalankan ulang.
        $outAgain = [];
        $rcAgain = 0;
        exec("php {$script} --clear-legacy --db={$dbName} 2>&1", $outAgain, $rcAgain);
        self::assertSame(0, $rcAgain);
        self::assertStringContainsString('migrated=0 verified=1 cleared_legacy=0', implode("\n", $outAgain));

        // 5. Fail-closed bila DATA_ENCRYPTION_KEY tidak diset.
        $outFail = [];
        $rcFail = 0;
        exec("DATA_ENCRYPTION_KEY='' php {$script} --dry-run --db={$dbName} 2>&1", $outFail, $rcFail);
        self::assertNotSame(0, $rcFail);
        self::assertStringContainsString('fail-closed', implode("\n", $outFail));
    }
}
