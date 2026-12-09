<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Rules\Escalation;
use MotoGuard\Support\Env;

/** Insiden: daftar alert, ack, eskalasi manual, log tindakan (termasuk kirim WA). */
final class ApiAlertController
{
    public const TYPES = [
        'geofence_exit' => 'Keluar zona', 'geofence_return' => 'Kembali ke zona', 'overspeed' => 'Ngebut',
        'signal_lost' => 'Sinyal hilang', 'signal_back' => 'Sinyal kembali', 'overdue' => 'Lewat jatuh tempo',
        'battery_cut' => 'Aki dicabut', 'theft_suspect' => 'Curiga dicuri', 'engine_cut' => 'Mesin dimatikan',
        'engine_restore' => 'Mesin dihidupkan',
    ];
    public const SEVERITIES = ['kritis' => 'Kritis', 'bahaya' => 'Bahaya', 'peringatan' => 'Peringatan', 'info' => 'Info'];
    public const ACTIONS = ['ack' => 'Ditandai ditangani', 'eskalasi' => 'Eskalasi', 'wa' => 'Kirim WhatsApp', 'catatan' => 'Catatan',
        'engine_cut' => 'Perintah matikan mesin', 'engine_restore' => 'Perintah hidupkan mesin'];
    /** Nomor demo (fiktif) bila penyewa tidak punya nomor yang bisa dipakai — no HP asli disimpan tersamar. */
    public const WA_DEMO = '6281200000000';

    public function __construct(private App $app) {}

    private function userId(Request $req): ?int
    {
        $id = (int) ($req->attrs['user']['id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(string $state, string $severity): array
    {
        $w = ['1 = 1'];
        $a = [];
        if ($state === 'terbuka') {
            $w[] = 'a.ack_at IS NULL';
        }
        if (isset(self::SEVERITIES[$severity])) {
            $w[] = 'a.severity = ?';
            $a[] = $severity;
        }

        return [implode(' AND ', $w), $a];
    }

    /** @return list<array<string, mixed>> */
    private function list(string $state, string $severity, int $limit = 200): array
    {
        [$w, $a] = $this->where($state, $severity);
        $st = $this->app->db()->prepare(
            "SELECT a.*, u.plate, u.model, x.code AS rental_code, r.name AS renter_name, us.name AS ack_name
             FROM alerts a JOIN units u ON u.id = a.unit_id LEFT JOIN rentals x ON x.id = a.rental_id
             LEFT JOIN renters r ON r.id = x.renter_id LEFT JOIN users us ON us.id = a.ack_by
             WHERE {$w} ORDER BY (a.ack_at IS NULL) DESC, FIELD(a.severity, 'kritis', 'bahaya', 'peringatan', 'info'), a.created_at DESC
             LIMIT {$limit}",
        );
        $st->execute($a);

        return $st->fetchAll();
    }

    /** @return array<string, mixed>|null */
    private function find(int $id): ?array
    {
        $st = $this->app->db()->prepare(
            'SELECT a.*, u.plate, u.model, x.code AS rental_code, x.end_at AS rental_end_at, r.name AS renter_name, us.name AS ack_name
             FROM alerts a JOIN units u ON u.id = a.unit_id LEFT JOIN rentals x ON x.id = a.rental_id
             LEFT JOIN renters r ON r.id = x.renter_id LEFT JOIN users us ON us.id = a.ack_by WHERE a.id = ?',
        );
        $st->execute([$id]);
        $r = $st->fetch();

        return $r === false ? null : $r;
    }

    /** @return list<array<string, mixed>> */
    private function actions(int $alertId): array
    {
        $st = $this->app->db()->prepare(
            'SELECT x.action, x.note, x.created_at, u.name FROM alert_actions x LEFT JOIN users u ON u.id = x.user_id WHERE x.alert_id = ? ORDER BY x.created_at, x.id',
        );
        $st->execute([$alertId]);

        return $st->fetchAll();
    }

    private function log(int $alertId, ?int $userId, string $action, ?string $note): void
    {
        $this->app->db()->prepare('INSERT INTO alert_actions (alert_id, user_id, action, note, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$alertId, $userId, $action, $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null, $this->app->clock()->now()->format('Y-m-d H:i:s.v')]);
    }

    /**
     * Pesan WA siap kirim (bahasa santun, tanpa data pribadi selain nama & plat).
     *
     * @param array<string, mixed> $a
     */
    public static function waText(array $a): string
    {
        $what = match ($a['type']) {
            'geofence_exit' => 'berada di luar zona sewa yang disepakati. Mohon kembali ke wilayah Kota Bandung; biaya luar zona Rp 20.000/jam berlaku',
            'overspeed' => 'terdeteksi melaju di atas 70 km/j. Mohon berkendara lebih pelan demi keselamatan',
            'overdue' => 'sudah melewati jadwal pengembalian. Mohon kabari kapan unit dikembalikan; denda telat berlaku per jam',
            'signal_lost', 'battery_cut', 'theft_suspect' => 'tidak mengirim sinyal GPS. Mohon segera hubungi kami dan kabarkan posisi Anda',
            default => 'memerlukan konfirmasi dari Anda',
        };
        $name = $a['renter_name'] ?? 'Bapak/Ibu';

        return "Halo {$name}, kami dari rental motor. Unit {$a['plate']} yang Anda sewa {$what}. Terima kasih.";
    }

    /** @param array<string, mixed> $a */
    public static function waLink(array $a): string
    {
        return 'https://wa.me/' . (Env::get('WA_DEMO_NUMBER') ?? self::WA_DEMO) . '?text=' . rawurlencode(self::waText($a));
    }

    public function page(Request $req): Response
    {
        $state = (string) ($req->query['s'] ?? 'terbuka');
        $state = in_array($state, ['terbuka', 'semua'], true) ? $state : 'terbuka';
        $sev = (string) ($req->query['sev'] ?? '');
        $id = (int) ($req->query['id'] ?? 0);
        $detail = $id > 0 ? $this->find($id) : null;
        $counts = $this->app->db()->query(
            "SELECT COUNT(*) semua, COALESCE(SUM(ack_at IS NULL), 0) terbuka, COALESCE(SUM(ack_at IS NULL AND severity = 'kritis'), 0) kritis,
                    COALESCE(SUM(ack_at IS NULL AND severity = 'bahaya'), 0) bahaya, COALESCE(SUM(ack_at IS NULL AND severity = 'peringatan'), 0) peringatan,
                    COALESCE(SUM(ack_at IS NULL AND severity = 'info'), 0) info FROM alerts",
        )->fetch();

        return (new Page($this->app))->render($req, 'pages/insiden', 'Insiden', 'insiden', [
            'alerts' => $this->list($state, $sev), 'state' => $state, 'sev' => $sev, 'counts' => array_map('intval', $counts ?: []),
            'detail' => $detail, 'log' => $detail !== null ? $this->actions($id) : [],
            'scripts' => ['/assets/js/insiden.js'],
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'boot' => PageController::mapBoot($this->app),
        ]);
    }

    public function index(Request $req): Response
    {
        $state = (string) ($req->query['state'] ?? 'open') === 'open' ? 'terbuka' : 'semua';

        return Response::json(['alerts' => $this->list($state, (string) ($req->query['severity'] ?? ''))]);
    }

    /** POST /api/alerts/{id}/ack — tandai ditangani (+ catatan opsional). */
    public function ack(Request $req): Response
    {
        $a = $this->find((int) $req->param('id')) ?? throw HttpException::notFound('Alert tidak ditemukan');
        if ($a['ack_at'] === null) {
            $this->app->db()->prepare('UPDATE alerts SET ack_at = ?, ack_by = ? WHERE id = ? AND ack_at IS NULL')
                ->execute([$this->app->clock()->now()->format('Y-m-d H:i:s.v'), $this->userId($req), $a['id']]);
            $this->log((int) $a['id'], $this->userId($req), 'ack', $req->str('note'));
        }

        return Response::json(['ok' => true, 'id' => (int) $a['id']]);
    }

    /** POST /api/alerts/{id}/escalate — eskalasi manual ke pemilik. */
    public function escalate(Request $req): Response
    {
        $a = $this->find((int) $req->param('id')) ?? throw HttpException::notFound('Alert tidak ditemukan');
        if ($a['ack_at'] !== null) {
            throw HttpException::conflict('Alert sudah ditangani.');
        }
        if ((int) $a['escalation_level'] >= Escalation::MAX_LEVEL) {
            throw HttpException::conflict('Alert sudah di level tertinggi (pemilik).');
        }
        $sev = Escalation::raise((string) $a['severity']);
        $this->app->db()->prepare('UPDATE alerts SET escalation_level = ?, severity = ? WHERE id = ?')->execute([Escalation::MAX_LEVEL, $sev, $a['id']]);
        $this->log((int) $a['id'], $this->userId($req), 'eskalasi', 'Manual ke ' . Escalation::LEVELS[2] . ($req->str('note') !== '' ? ': ' . $req->str('note') : ''));

        return Response::json(['ok' => true, 'id' => (int) $a['id'], 'severity' => $sev]);
    }

    /** POST /api/alerts/{id}/log — catatan atau "WA dikirim". */
    public function note(Request $req): Response
    {
        $a = $this->find((int) $req->param('id')) ?? throw HttpException::notFound('Alert tidak ditemukan');
        $action = $req->str('action', 'catatan');
        if (!in_array($action, ['wa', 'catatan'], true)) {
            throw HttpException::validation(['action' => 'Aksi tidak dikenal.']);
        }
        if ($action === 'catatan' && mb_strlen($req->str('note')) < 3) {
            throw HttpException::validation(['note' => 'Tulis catatan singkat.']);
        }
        $this->log((int) $a['id'], $this->userId($req), $action, $action === 'wa' ? 'Template pesan dibuka di WhatsApp' : $req->str('note'));

        return Response::json(['ok' => true]);
    }
}
