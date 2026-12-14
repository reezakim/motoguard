<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Geo;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\CommandRepo;

/**
 * /demo + /api/demo/* — memicu skenario simulator (SIMULATOR.md §Skenario). Hanya aktif bila DEMO_MODE=true;
 * selain itu semua rute 404.
 */
final class DemoController
{
    /** kode => [judul, penjelasan, alert yang diharapkan, ikon, perkiraan waktu sampai alert (diukur)]; urutan = pintasan Shift+1..6. */
    public const SCENARIOS = [
        'luar_zona' => ['Keluar zona', 'Motor menuju Padalarang, diam 3 menit, lalu pulang.', 'Keluar zona, lalu kembali ke zona', 'route', '±5 mnt (jarak nyata Pasteur → batas Cimahi ±4 km)'],
        'ngebut' => ['Ngebut', 'Kecepatan 80–95 km/j selama 60 detik.', 'Ngebut', 'gauge', '±15 dtk'],
        'telat' => ['Telat kembali', 'Jadwal kembali sewa diubah ke 2 menit lalu; motor tetap jalan.', 'Telat', 'clock', '±5 dtk'],
        'curi_cabut_aki' => ['Curi & cabut aki', 'Melaju ke luar kota, 40 detik kemudian aki dicabut dan sinyal hilang.', 'Aki dicabut, sinyal hilang', 'plug-connected-x', 'aki ±45 dtk, sinyal hilang ±2 mnt'],
        'sinyal_kembali' => ['Sinyal kembali', 'Unit yang hilang mengirim lagi dari ±1 km posisi terakhir.', 'Sinyal kembali', 'antenna-bars-5', '±5 dtk'],
        'reset' => ['Reset demo', 'Semua motor normal, alert terbuka ditandai ditangani, mesin dihidupkan, sewa telat diperpanjang 3 jam.', '—', 'refresh', 'langsung'],
    ];

    /** Pasteur: awal rute keluar-padalarang; unit terdekat lebih cepat keluar zona. */
    private const EXIT_START = [-6.8935, 107.5850];

    /** Unit yang sedang bermasalah berat tidak dipilih otomatis untuk skenario baru. */
    private const BUSY_STATES = ['sinyal_hilang', 'mesin_mati_paksa'];

    public function __construct(private App $app) {}

    private function guard(): void
    {
        if (App::isProd() || !Page::demoMode()) {
            throw HttpException::notFound();
        }
    }

    public function page(Request $req): Response
    {
        $this->guard();

        return (new Page($this->app))->render($req, 'pages/demo', 'Demo', 'demo', [
            'scenarios' => self::SCENARIOS,
            'units' => $this->units(),
            'scripts' => ['/assets/js/demo.js'],
        ]);
    }

    /** GET /api/demo/status */
    public function status(Request $req): Response
    {
        $this->guard();
        $runs = $this->app->db()->query(
            'SELECT s.id, s.scenario, s.status, s.created_at, u.id AS unit_id, u.plate
             FROM sim_control s LEFT JOIN units u ON u.id = s.unit_id ORDER BY s.id DESC LIMIT 8',
        )->fetchAll();
        $last = $this->app->db()->query('SELECT MAX(l.recorded_at) FROM unit_live l')->fetchColumn();

        return Response::json([
            'runs' => array_map(static fn(array $r): array => [
                'id' => (int) $r['id'],
                'scenario' => (string) $r['scenario'],
                'label' => self::SCENARIOS[$r['scenario']][0] ?? (string) $r['scenario'],
                'status' => (string) $r['status'],
                'created_at' => (string) $r['created_at'],
                'unit_id' => $r['unit_id'] !== null ? (int) $r['unit_id'] : null,
                'plate' => $r['plate'],
            ], $runs),
            'units' => $this->units(),
            'last_packet_at' => $last !== false ? $last : null,
        ]);
    }

    /** POST /api/demo/scenario {scenario, unit_id?} */
    public function scenario(Request $req): Response
    {
        $this->guard();
        $name = $req->str('scenario');
        if (!isset(self::SCENARIOS[$name])) {
            throw HttpException::validation(['scenario' => 'Skenario tidak dikenal. Pilih salah satu kartu.']);
        }
        if ($name === 'reset') {
            return Response::json(['ok' => true, 'scenario' => 'reset', 'unit' => null, 'reset' => $this->reset($req)], 201);
        }
        $unit = $this->resolveUnit($name, (int) $req->str('unit_id'));
        $db = $this->app->db();
        $now = $this->app->clock()->now();
        if ($name === 'telat') {
            $db->prepare("UPDATE rentals SET end_at = ? WHERE unit_id = ? AND status = 'aktif'")
                ->execute([$now->modify('-2 minutes')->format('Y-m-d H:i:s.v'), $unit['id']]);
        }
        $db->prepare('INSERT INTO sim_control (scenario, unit_id, created_at) VALUES (?, ?, ?)')
            ->execute([$name, $unit['id'], $now->format('Y-m-d H:i:s.v')]);

        return Response::json([
            'ok' => true,
            'id' => (int) $db->lastInsertId(),
            'scenario' => $name,
            'unit' => ['id' => (int) $unit['id'], 'plate' => (string) $unit['plate']],
            'expect' => self::SCENARIOS[$name][2],
            'wait' => self::SCENARIOS[$name][4],
        ], 201);
    }

    /**
     * Unit sasaran: yang dipilih (divalidasi), atau otomatis unit disewa pertama yang cocok.
     *
     * @return array{id: int, plate: string, model: string, live_state: string, rented: bool, lat: ?float, lng: ?float}
     */
    private function resolveUnit(string $name, int $unitId): array
    {
        $candidates = $this->units();
        $fits = static function (array $u) use ($name): bool {
            if ($name === 'sinyal_kembali') {
                return $u['live_state'] === 'sinyal_hilang';
            }

            return $u['rented'] && !in_array($u['live_state'], self::BUSY_STATES, true);
        };
        if ($unitId > 0) {
            foreach ($candidates as $u) {
                if ($u['id'] === $unitId) {
                    if (!$fits($u)) {
                        throw HttpException::conflict($name === 'sinyal_kembali'
                            ? "{$u['plate']} tidak sedang hilang sinyal. Jalankan \"Curi & cabut aki\" dulu."
                            : "{$u['plate']} tidak bisa dipakai: harus sedang disewa dan tidak hilang sinyal / mesin dimatikan.");
                    }

                    return $u;
                }
            }
            throw HttpException::validation(['unit_id' => 'Unit tidak ditemukan.']);
        }
        if (in_array($name, ['luar_zona', 'curi_cabut_aki'], true)) {
            usort($candidates, static fn(array $a, array $b): int => self::toExit($a) <=> self::toExit($b));
        }
        foreach ($candidates as $u) {
            if ($fits($u) && ($name !== 'telat' || $u['live_state'] !== 'telat')) {
                return $u;
            }
        }
        throw HttpException::conflict($name === 'sinyal_kembali'
            ? 'Tidak ada unit yang hilang sinyal. Jalankan "Curi & cabut aki" dulu.'
            : 'Tidak ada unit disewa yang bisa dipakai. Aktifkan sewa di halaman Sewa atau jalankan Reset demo.');
    }

    /** @param array{lat: ?float, lng: ?float} $u */
    private static function toExit(array $u): float
    {
        return $u['lat'] === null || $u['lng'] === null ? INF : Geo::haversine($u['lat'], $u['lng'], self::EXIT_START[0], self::EXIT_START[1]);
    }

    /**
     * Unit ber-GPS, disewa dulu.
     *
     * @return list<array{id: int, plate: string, model: string, live_state: string, rented: bool, lat: ?float, lng: ?float}>
     */
    private function units(): array
    {
        $rows = $this->app->db()->query(
            "SELECT u.id, u.plate, u.model, COALESCE(l.live_state, 'parkir') AS live_state, l.lat, l.lng,
                    EXISTS (SELECT 1 FROM rentals x WHERE x.unit_id = u.id AND x.status = 'aktif') AS rented
             FROM units u JOIN devices d ON d.unit_id = u.id LEFT JOIN unit_live l ON l.unit_id = u.id
             WHERE u.status <> 'nonaktif' ORDER BY rented DESC, u.plate",
        )->fetchAll();

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'plate' => (string) $r['plate'],
            'model' => (string) $r['model'],
            'live_state' => (string) $r['live_state'],
            'rented' => (bool) $r['rented'],
            'lat' => $r['lat'] !== null ? (float) $r['lat'] : null,
            'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
        ], $rows);
    }

    /** @return array{alerts: int, engines: int, rentals: int} */
    private function reset(Request $req): array
    {
        $db = $this->app->db();
        $now = $this->app->clock()->now();
        $ts = $now->format('Y-m-d H:i:s.v');
        $userId = (int) ($req->attrs['user']['id'] ?? 0) ?: null;

        $db->beginTransaction();
        try {
            $ids = $db->query('SELECT id FROM alerts WHERE ack_at IS NULL')->fetchAll(\PDO::FETCH_COLUMN);
            if ($ids !== []) {
                $ack = $db->prepare('UPDATE alerts SET ack_at = ?, ack_by = ? WHERE id = ? AND ack_at IS NULL');
                $log = $db->prepare("INSERT INTO alert_actions (alert_id, user_id, action, note, created_at) VALUES (?, ?, 'ack', 'Reset demo', ?)");
                foreach ($ids as $id) {
                    $ack->execute([$ts, $userId, $id]);
                    $log->execute([$id, $userId, $ts]);
                }
            }
            // Mesin yang dimatikan → perintah hidupkan lewat jalur perangkat yang sama (tanpa duplikat).
            $cut = $db->query(
                "SELECT d.id FROM unit_live l JOIN devices d ON d.unit_id = l.unit_id WHERE l.engine_cut = 1
                 AND NOT EXISTS (SELECT 1 FROM commands c WHERE c.device_id = d.id AND c.type = 'engine_restore' AND c.status IN ('pending', 'sent'))",
            )->fetchAll(\PDO::FETCH_COLUMN);
            $cmd = new CommandRepo($db);
            foreach ($cut as $deviceId) {
                $cmd->enqueue((string) $deviceId, 'engine_restore', $userId);
            }
            $late = $db->prepare("UPDATE rentals SET end_at = ? WHERE status = 'aktif' AND end_at < ?");
            $late->execute([$now->modify('+3 hours')->format('Y-m-d H:i:s.v'), $ts]);
            $rentals = $late->rowCount();
            $db->prepare("INSERT INTO sim_control (scenario, unit_id, created_at) VALUES ('reset', NULL, ?)")->execute([$ts]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return ['alerts' => count($ids), 'engines' => count($cut), 'rentals' => $rentals];
    }
}
