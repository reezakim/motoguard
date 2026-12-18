<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Bulk;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Rules\Escalation;
use MotoGuard\Support\Env;

/** Insiden: daftar alert, ack, eskalasi manual, log tindakan (termasuk kirim WA). */
final class ApiAlertController
{
    /** Tipe insiden operasional non-GPS (produksi) + label kompatibilitas legacy. */
    public const OPERATIONAL_TYPES = [
        'overdue' => 'Lewat jatuh tempo',
        'keterlambatan' => 'Keterlambatan',
        'gagal_hadir' => 'Gagal hadir / batal mendadak',
        'kendala_komunikasi' => 'Kendala komunikasi',
        'kerusakan_unit' => 'Kerusakan unit',
        'laporan_manual' => 'Laporan manual petugas',
    ];
    public const TYPES = self::OPERATIONAL_TYPES + [
        'geofence_exit' => 'Keluar zona', 'geofence_return' => 'Kembali ke zona', 'overspeed' => 'Ngebut',
        'signal_lost' => 'Sinyal hilang', 'signal_back' => 'Sinyal kembali',
        'battery_cut' => 'Aki dicabut (legacy)', 'theft_suspect' => 'Curiga dibawa kabur',
        'phone_battery_low' => 'Baterai HP penyewa rendah',
        'engine_cut' => 'Mesin dimatikan (legacy)', 'engine_restore' => 'Mesin dihidupkan (legacy)',
    ];
    public const SEVERITIES = ['kritis' => 'Kritis', 'bahaya' => 'Bahaya', 'peringatan' => 'Peringatan', 'info' => 'Info'];
    public const ACTIONS = ['ack' => 'Ditandai ditangani', 'eskalasi' => 'Eskalasi', 'wa' => 'Kirim WhatsApp', 'catatan' => 'Catatan',
        'sinyal_kembali' => 'Sinyal kembali (otomatis)', 'dibuka_lagi' => 'Dibuka lagi (otomatis)'];
    /** Nomor demo (fiktif) bila penyewa tidak punya nomor yang bisa dipakai — no HP asli disimpan tersamar. */
    public const WA_DEMO = '6281200000000';

    public function __construct(private App $app) {}

    private function userId(Request $req): ?int
    {
        $id = (int) ($req->attrs['user']['id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    public const STATUS_FILTERS = [
        'terbuka' => 'Terbuka',
        'ditangani' => 'Ditangani',
        'semua' => 'Semua status',
    ];

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(string $state, string $severity, string $q = ''): array
    {
        $w = ['1 = 1'];
        $a = [];
        if ($state === 'terbuka') {
            $w[] = 'a.ack_at IS NULL';
        } elseif ($state === 'ditangani') {
            $w[] = 'a.ack_at IS NOT NULL';
        }
        if (isset(self::SEVERITIES[$severity])) {
            $w[] = 'a.severity = ?';
            $a[] = $severity;
        }
        if ($q !== '') {
            $w[] = '(a.message LIKE ? OR u.plate LIKE ? OR x.code LIKE ?)';
            array_push($a, "%{$q}%", "%{$q}%", "%{$q}%");
        }

        return [implode(' AND ', $w), $a];
    }

    /** @return list<array<string, mixed>> */
    private function list(string $state, string $severity, int $limit = 200, int $offset = 0, string $q = ''): array
    {
        [$w, $a] = $this->where($state, $severity, $q);
        $st = $this->app->db()->prepare(
            "SELECT a.*, u.plate, u.model, x.code AS rental_code, COALESCE(r.name, r.code) AS renter_name, us.name AS ack_name
             FROM alerts a JOIN units u ON u.id = a.unit_id LEFT JOIN rentals x ON x.id = a.rental_id
             LEFT JOIN renters r ON r.id = x.renter_id LEFT JOIN users us ON us.id = a.ack_by
             WHERE {$w} ORDER BY (a.ack_at IS NULL) DESC, FIELD(a.severity, 'kritis', 'bahaya', 'peringatan', 'info'), a.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
        );
        $st->execute($a);

        return $st->fetchAll();
    }

    private function countFiltered(string $state, string $severity, string $q = ''): int
    {
        [$w, $a] = $this->where($state, $severity, $q);
        $st = $this->app->db()->prepare(
            "SELECT COUNT(*) FROM alerts a JOIN units u ON u.id = a.unit_id LEFT JOIN rentals x ON x.id = a.rental_id WHERE {$w}",
        );
        $st->execute($a);

        return (int) $st->fetchColumn();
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
            'overdue', 'keterlambatan' => 'sudah melewati jadwal pengembalian. Mohon kabari kapan unit dikembalikan; denda keterlambatan berlaku per jam',
            'kendala_komunikasi' => 'memerlukan konfirmasi segera dari Anda. Mohon hubungi admin rental',
            'kerusakan_unit' => 'memerlukan konfirmasi terkait kondisi kendaraan. Mohon hubungi kami',
            default => 'memerlukan konfirmasi operasional dari Anda',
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
        $rawState = (string) ($req->query['status'] ?? $req->query['s'] ?? 'terbuka');
        $state = isset(self::STATUS_FILTERS[$rawState]) ? $rawState : 'terbuka';
        $sev = (string) ($req->query['sev'] ?? '');
        $q = trim((string) ($req->query['q'] ?? ''));
        $perPage = 15;
        $totalItems = $this->countFiltered($state, $sev, $q);
        $totalPages = max(1, (int) ceil($totalItems / $perPage));
        $pageNum = min(max(1, (int) ($req->query['page'] ?? 1)), $totalPages);
        $id = (int) ($req->query['id'] ?? 0);
        $detail = $id > 0 ? $this->find($id) : null;
        $counts = $this->app->db()->query(
            "SELECT COUNT(*) semua, COALESCE(SUM(ack_at IS NULL), 0) terbuka, COALESCE(SUM(ack_at IS NULL AND severity = 'kritis'), 0) kritis,
                    COALESCE(SUM(ack_at IS NULL AND severity = 'bahaya'), 0) bahaya, COALESCE(SUM(ack_at IS NULL AND severity = 'peringatan'), 0) peringatan,
                    COALESCE(SUM(ack_at IS NULL AND severity = 'info'), 0) info FROM alerts",
        )->fetch();

        return (new Page($this->app))->render($req, 'pages/insiden', 'Insiden Operasional', 'insiden', [
            'alerts' => $this->list($state, $sev, $perPage, ($pageNum - 1) * $perPage, $q),
            'totalItems' => $totalItems,
            'page' => $pageNum,
            'totalPages' => $totalPages,
            'state' => $state, 'sev' => $sev, 'q' => $q, 'counts' => array_map('intval', $counts ?: []),
            'detail' => $detail, 'log' => $detail !== null ? $this->actions($id) : [],
            'units' => $this->app->db()->query("SELECT id, code, plate, model FROM units WHERE status <> 'nonaktif' ORDER BY code")->fetchAll(),
            'scripts' => ['/assets/js/insiden.js'],
        ]);
    }

    public function index(Request $req): Response
    {
        $state = (string) ($req->query['state'] ?? 'open') === 'open' ? 'terbuka' : 'semua';

        return Response::json(['alerts' => $this->list($state, (string) ($req->query['severity'] ?? ''))]);
    }

    /** POST /api/alerts — catat insiden operasional manual (non-GPS). */
    public function create(Request $req): Response
    {
        $unitId = (int) $req->input('unit_id', 0);
        $rentalId = (int) $req->input('rental_id', 0);
        $type = $req->str('type', 'laporan_manual');
        $severity = $req->str('severity', 'peringatan');
        $message = mb_substr($req->str('message'), 0, 500);

        $err = [];
        $st = $this->app->db()->prepare('SELECT id FROM units WHERE id = ?');
        $st->execute([$unitId]);
        if ($st->fetchColumn() === false) {
            $err['unit_id'] = 'Pilih unit motor yang valid.';
        }
        if (!isset(self::OPERATIONAL_TYPES[$type])) {
            $err['type'] = 'Pilih jenis insiden operasional yang valid.';
        }
        if (!isset(self::SEVERITIES[$severity])) {
            $err['severity'] = 'Pilih tingkat keparahan yang valid.';
        }
        if (mb_strlen($message) < 5) {
            $err['message'] = 'Tulis kronologi atau catatan insiden minimal 5 karakter.';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Data insiden operasional belum valid.');
        }

        $actorId = $this->userId($req);
        $now = $this->app->clock()->now()->format('Y-m-d H:i:s.v');
        $this->app->db()->prepare(
            'INSERT INTO alerts (unit_id, rental_id, type, severity, message, created_by, created_at, escalation_level)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
        )->execute([$unitId, $rentalId > 0 ? $rentalId : null, $type, $severity, $message, $actorId, $now]);
        $id = (int) $this->app->db()->lastInsertId();
        $this->app->audit()->record($actorId, 'incident_created', 'alert', $id, 'success', "type={$type};severity={$severity}");

        return Response::json(['ok' => true, 'id' => $id, 'type' => $type, 'severity' => $severity], 201);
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

    /** POST /api/alerts/bulk-ack: tandai banyak alert ditangani sekaligus. */
    public function bulkAck(Request $req): Response
    {
        $ids = Bulk::ids($req);
        $user = $this->userId($req);
        $now = $this->app->clock()->now()->format('Y-m-d H:i:s.v');
        $note = $req->str('note');

        return Bulk::run(
            $ids,
            function (int $id) use ($user, $now, $note): array {
                $a = $this->find($id) ?? throw HttpException::notFound('Sudah tidak ada.');
                if ($a['ack_at'] !== null) {
                    throw HttpException::conflict('Sudah ditangani.');
                }
                $this->app->db()->prepare('UPDATE alerts SET ack_at = ?, ack_by = ? WHERE id = ? AND ack_at IS NULL')->execute([$now, $user, $id]);
                $this->log($id, $user, 'ack', $note);

                return ['label' => $this->label($a), 'result' => 'ditangani'];
            },
            fn(int $id): string => $this->label($this->find($id)),
        );
    }

    /** POST /api/alerts/bulk-delete: hapus alert (admin), mis. alert uji atau duplikat lama. */
    public function bulkDelete(Request $req): Response
    {
        $ids = Bulk::ids($req);
        Bulk::confirmDelete($req);
        $user = $this->userId($req);

        return Bulk::run(
            $ids,
            function (int $id) use ($user): array {
                $a = $this->find($id) ?? throw HttpException::notFound('Sudah tidak ada.');
                $this->app->db()->prepare('DELETE FROM alerts WHERE id = ?')->execute([$id]);
                $this->app->audit()->record($user, 'alert_deleted', 'alert', $id, 'success', sprintf('type=%s;plate=%s', $a['type'], $a['plate']));

                return ['label' => $this->label($a), 'result' => 'dihapus'];
            },
            fn(int $id): string => $this->label($this->find($id)),
        );
    }

    /** @param array<string, mixed>|null $a */
    private function label(?array $a): string
    {
        return $a === null ? 'Alert' : sprintf('%s · %s', $a['plate'], self::TYPES[$a['type']] ?? $a['type']);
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
