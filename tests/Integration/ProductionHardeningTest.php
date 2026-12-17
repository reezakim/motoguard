<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Http\Request;

/**
 * Uji hardening produksi (Phase 5):
 * - GPS_TRACKING membuka ingest/live/replay; kontrol mesin sudah tidak ada sama sekali.
 * - Rute demo dan rekap keuangan 404 pada APP_ENV=prod walau env salah diset.
 * - Konfigurasi compose.yaml produksi tidak menjalankan simulator, menyetel DEMO_MODE=false, dan memakai volume privat di luar webroot.
 * - .env.example mendeklarasikan semua kunci enkripsi sebagai variabel kosong (tanpa nilai rahasia).
 */
final class ProductionHardeningTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_ENV=prod');
        putenv('DEMO_MODE=false');
        putenv('GPS_TRACKING=false');
        putenv('DEMO_SIM=false');
        $this->login('admin');
        $this->unit(1, 'tersedia', 100000);
    }

    protected function tearDown(): void
    {
        putenv('APP_ENV');
        putenv('DEMO_MODE');
        putenv('GPS_TRACKING');
        putenv('DEMO_SIM');
        parent::tearDown();
    }

    public function testTrackingOffAndDemoRoutesReturn404InProd(): void
    {
        // Salah konfigurasi (DEMO_MODE/DEMO_SIM=true di prod) tetap tidak boleh membuka rute demo.
        foreach ([false, true] as $misconfigured) {
            putenv('DEMO_MODE=' . ($misconfigured ? 'true' : 'false'));
            putenv('DEMO_SIM=' . ($misconfigured ? 'true' : 'false'));

            self::assertSame(404, $this->request('GET', '/ingest/osmand')->status);
            self::assertSame(404, $this->request('POST', '/ingest/osmand')->status);
            self::assertSame(404, $this->api('GET', '/api/live')[0]);
            self::assertSame(404, $this->api('GET', '/api/units/1/track')[0]);
            self::assertSame(404, $this->request('GET', '/replay')->status);
            self::assertSame(404, $this->request('GET', '/demo')->status);
            self::assertSame(404, $this->api('GET', '/api/demo/status')[0]);
            self::assertSame(404, $this->api('POST', '/api/demo/scenario', ['scenario' => 'ngebut'])[0]);
            self::assertSame(404, $this->request('GET', '/rekap')->status);
            self::assertSame(404, $this->api('GET', '/api/rekap')[0]);
            self::assertSame(404, $this->request('GET', '/_ui')->status);
        }
    }

    public function testGpsTrackingOpensIngestAndLiveInProdButNoEngineControl(): void
    {
        putenv('GPS_TRACKING=true');

        self::assertSame(400, $this->request('GET', '/ingest/osmand')->status, 'rute ada, paket kosong ditolak validasi');
        self::assertSame(200, $this->api('GET', '/api/live')[0]);
        self::assertSame(200, $this->api('GET', '/api/units/1/track')[0]);
        self::assertSame(200, $this->request('GET', '/replay')->status);
        self::assertSame(404, $this->request('GET', '/demo')->status);
        self::assertSame(404, $this->request('POST', '/ingest/commands/1/ack')->status);
        self::assertSame(404, $this->api('POST', '/api/units/1/engine', ['action' => 'cut', 'plate' => 'D 1001 AB'])[0]);
        self::assertSame(404, $this->api('GET', '/api/commands/1')[0]);
    }

    public function testProductionComposeAndEnvExampleAreHardened(): void
    {
        $root = dirname(__DIR__, 2);
        $compose = (string) file_get_contents($root . '/compose.yaml');
        self::assertStringNotContainsString("\n  simulator:", $compose, 'compose.yaml produksi tidak boleh memuat service simulator');
        self::assertStringContainsString('DEMO_MODE: "false"', $compose);
        self::assertStringContainsString('DEMO_SIM: "false"', $compose);
        self::assertStringContainsString('GPS_TRACKING: ${GPS_TRACKING:-true}', $compose);
        self::assertStringContainsString('SIGNAL_LOST_SEC: "600"', $compose);
        self::assertStringContainsString('private_uploads:/var/lib/motoguard/private', $compose);

        $envEx = (string) file_get_contents($root . '/.env.example');
        self::assertStringContainsString('DEMO_MODE=false', $envEx);
        self::assertStringContainsString('GPS_TRACKING=true', $envEx);
        self::assertStringContainsString('DEMO_SIM=false', $envEx);
        self::assertStringContainsString("APP_KEY=\n", $envEx);
        self::assertStringContainsString("DATA_ENCRYPTION_KEY=\n", $envEx);
        self::assertStringContainsString("DOCUMENT_ENCRYPTION_KEY=\n", $envEx);
        self::assertStringContainsString("BACKUP_AGE_RECIPIENT=\n", $envEx);
    }

    public function testOperationalAdminPagesContainNoRealTimeTrackingClaims(): void
    {
        $home = $this->app()->kernel()->handle(new Request('GET', '/'));
        self::assertSame(200, $home->status);
        self::assertStringContainsString('Dashboard Operasional', $home->body);
        self::assertStringNotContainsString('Peta Live', $home->body);
        self::assertStringNotContainsString('/rekap', $home->body);

        $lokasi = $this->app()->kernel()->handle(new Request('GET', '/lokasi'));
        self::assertSame(200, $lokasi->status);
        self::assertStringContainsString('bukan pelacakan motor real-time', strtolower($lokasi->body));
        self::assertSame('private, no-store', $lokasi->headers['Cache-Control']);
    }
}
