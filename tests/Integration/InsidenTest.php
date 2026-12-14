<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

final class InsidenTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->login();
        $this->unit(1, 'disewa');
        self::pdo()->exec("INSERT INTO alerts (id, unit_id, type, severity, message, data, created_at, escalation_level) VALUES
            (1, 1, 'overdue', 'bahaya', 'D 1001 AB melewati jatuh tempo.', NULL, '2026-12-09 07:59:00', 1),
            (2, 1, 'kendala_komunikasi', 'peringatan', 'Penyewa belum merespons konfirmasi.', NULL, '2026-12-09 07:58:00', 1)");
    }

    /** @return list<int> */
    private function tickerIds(): array
    {
        return array_map('intval', array_column($this->api('GET', '/api/alerts?state=open')[1]['alerts'], 'id'));
    }

    public function testCanCreateManualOperationalIncident(): void
    {
        [$st, $body] = $this->api('POST', '/api/alerts', [
            'unit_id' => 1,
            'type' => 'gagal_hadir',
            'severity' => 'peringatan',
            'message' => 'Penyewa tidak hadir saat jadwal serah terima di cabang.',
        ]);
        self::assertSame(201, $st);
        self::assertSame('gagal_hadir', $body['type']);
    }

    public function testAckRemovesFromTickerAndLogs(): void
    {
        self::assertEqualsCanonicalizing([1, 2], $this->tickerIds());
        [$st] = $this->api('POST', '/api/alerts/1/ack', ['note' => 'Penyewa ditelepon']);
        self::assertSame(200, $st);
        self::assertSame([2], $this->tickerIds());
        $log = self::pdo()->query('SELECT action, note, user_id FROM alert_actions WHERE alert_id = 1')->fetch();
        self::assertSame(['ack', 'Penyewa ditelepon', 1], array_values($log));
        // Ack ulang tidak menggandakan log.
        $this->api('POST', '/api/alerts/1/ack');
        self::assertSame(1, (int) self::pdo()->query('SELECT COUNT(*) FROM alert_actions')->fetchColumn());
    }

    public function testManualEscalationRaisesSeverityOnce(): void
    {
        [, $b] = $this->api('POST', '/api/alerts/2/escalate');
        self::assertSame('bahaya', $b['severity']);
        self::assertSame(409, $this->api('POST', '/api/alerts/2/escalate')[0]);
        $this->api('POST', '/api/alerts/1/ack');
        self::assertSame(409, $this->api('POST', '/api/alerts/1/escalate')[0]);
    }

    public function testWaLogAndFilters(): void
    {
        self::assertSame(200, $this->api('POST', '/api/alerts/1/log', ['action' => 'wa'])[0]);
        self::assertSame(422, $this->api('POST', '/api/alerts/1/log', ['action' => 'hapus'])[0]);
        $this->api('POST', '/api/alerts/2/ack');
        self::assertCount(1, $this->api('GET', '/api/alerts?state=open')[1]['alerts']);
        self::assertCount(2, $this->api('GET', '/api/alerts?state=all')[1]['alerts']);
        foreach ([['s' => 'semua'], ['sev' => 'bahaya'], ['id' => '1'], ['id' => '2']] as $q) {
            $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/insiden', $q, [], []));
            self::assertSame(200, $res->status);
        }
        $res = $this->app()->kernel()->handle(new \MotoGuard\Http\Request('GET', '/insiden', ['id' => '1'], [], []));
        self::assertStringContainsString('https://wa.me/', $res->body);
        self::assertStringContainsString('Kirim WhatsApp', $res->body, 'log tindakan WA tampil');
    }
}
