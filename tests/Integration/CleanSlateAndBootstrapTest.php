<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Support\Env;
use MotoGuard\Support\Seeder;

/**
 * Uji CLI clean-slate reset (`bin/reset-dev-data.php`), first-admin bootstrap (`bin/bootstrap-admin.php`),
 * dan proteksi `bin/seed.php` agar seeding demo tidak pernah berjalan otomatis.
 */
final class CleanSlateAndBootstrapTest extends DbTestCase
{
    public function testFirstAdminBootstrapRequiresStrongPasswordAndBlocksSecondAdmin(): void
    {
        $script = escapeshellarg(dirname(__DIR__, 2) . '/bin/bootstrap-admin.php');
        $dbName = escapeshellarg(Env::get('DB_TEST_NAME', 'motoguard_test') ?? 'motoguard_test');

        // Kata sandi terlalu pendek (< 12 karakter) ditolak.
        $outWeak = [];
        $rcWeak = 0;
        exec("ADMIN_BOOTSTRAP_PASSWORD='pendek' php {$script} --email=owner@motoguard.test --name='Owner Utama' --db={$dbName} 2>&1", $outWeak, $rcWeak);
        self::assertNotSame(0, $rcWeak);
        self::assertSame(0, (int) self::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn());

        // Admin pertama berhasil dibuat dengan Argon2id.
        $outOk = [];
        $rcOk = 0;
        exec("ADMIN_BOOTSTRAP_PASSWORD='SandiAdminSangatKuat123!' php {$script} --email=owner@motoguard.test --name='Owner Utama' --db={$dbName} 2>&1", $outOk, $rcOk);
        self::assertSame(0, $rcOk, implode("\n", $outOk));
        $row = self::pdo()->query("SELECT email, role, password_hash FROM users WHERE email = 'owner@motoguard.test'")->fetch();
        self::assertSame('admin', $row['role']);
        self::assertTrue(password_verify('SandiAdminSangatKuat123!', (string) $row['password_hash']));

        // Percobaan membuat admin kedua melalui bootstrap DITOLAK (exit 3).
        $outDup = [];
        $rcDup = 0;
        exec("ADMIN_BOOTSTRAP_PASSWORD='SandiAdminLain123456!' php {$script} --email=rogue@motoguard.test --name='Rogue' --db={$dbName} 2>&1", $outDup, $rcDup);
        self::assertSame(3, $rcDup);
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn());
    }

    public function testDevResetClearsDemoDataPreservesSchemaMigrationsAndRefusesProd(): void
    {
        (new Seeder(self::pdo(), str_repeat('ab', 32), $this->clock))->run('sandi-demo-sementara');
        self::assertGreaterThan(0, (int) self::pdo()->query('SELECT COUNT(*) FROM renters')->fetchColumn());
        self::assertGreaterThan(0, (int) self::pdo()->query('SELECT COUNT(*) FROM units')->fetchColumn());
        self::assertGreaterThan(0, (int) self::pdo()->query('SELECT COUNT(*) FROM rentals')->fetchColumn());

        $reset = escapeshellarg(dirname(__DIR__, 2) . '/bin/reset-dev-data.php');
        $seed = escapeshellarg(dirname(__DIR__, 2) . '/bin/seed.php');
        $dbName = escapeshellarg(Env::get('DB_TEST_NAME', 'motoguard_test') ?? 'motoguard_test');

        // Ditolak pada APP_ENV=prod.
        $outProd = [];
        $rcProd = 0;
        exec("APP_ENV=prod php {$reset} --confirm-dev-reset --db={$dbName} 2>&1", $outProd, $rcProd);
        self::assertSame(2, $rcProd);

        // Ditolak tanpa --allow-demo-seed pada bin/seed.php.
        $outSeed = [];
        $rcSeed = 0;
        exec("APP_ENV=dev php {$seed} --db={$dbName} 2>&1", $outSeed, $rcSeed);
        self::assertSame(2, $rcSeed);

        // Reset dev berhasil, menghapus seluruh data demo sambil mempertahankan schema_migrations & admin.
        $outReset = [];
        $rcReset = 0;
        exec("APP_ENV=dev php {$reset} --confirm-dev-reset --db={$dbName} 2>&1", $outReset, $rcReset);
        self::assertSame(0, $rcReset, implode("\n", $outReset));

        foreach (['renters', 'units', 'rentals', 'alerts', 'alert_actions', 'risk_events', 'positions', 'devices', 'unit_live', 'sim_control'] as $t) {
            self::assertSame(0, (int) self::pdo()->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn(), "Tabel {$t} harus kosong setelah reset");
        }
        self::assertGreaterThan(0, (int) self::pdo()->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn());
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn());
    }
}
