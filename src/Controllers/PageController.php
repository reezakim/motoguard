<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Support\Env;

final class PageController
{
    public function __construct(private App $app) {}

    /**
     * Data awal peta (legacy dev/demo). Tidak digunakan untuk melacak motor di production.
     *
     * @return array{zones: list<array<string, mixed>>, config: array<string, mixed>}
     */
    public static function mapBoot(App $app): array
    {
        $zones = array_map(static fn(array $z): array => [
            'id' => (int) $z['id'],
            'name' => (string) $z['name'],
            'kind' => (string) $z['kind'],
            'geometry' => json_decode((string) $z['polygon'], true),
        ], $app->db()->query('SELECT id, name, kind, polygon FROM zones ORDER BY is_default DESC, id')->fetchAll());

        return [
            'zones' => $zones,
            'config' => [
                'pollMs' => 2000,
                'hiddenPollMs' => 10000,
                'feePerHour' => Env::int('ZONE_FEE_PER_HOUR', 20000),
                'overspeedKmh' => Env::int('OVERSPEED_KMH', 70),
                'signalLostSec' => Env::int('SIGNAL_LOST_SEC', 60),
                'demo' => App::demoSim(),
                'garage' => [-6.8915, 107.6170],
                'tileUrl' => \MotoGuard\Http\Kernel::tileUrl(),
            ],
        ];
    }

    /** Dashboard operasional admin/petugas (non-GPS): pengajuan, verifikasi, armada, keterlambatan. */
    public function home(Request $req): Response
    {
        $db = $this->app->db();
        $now = $this->app->clock()->now();
        $nowStr = $now->format('Y-m-d H:i:s.v');
        $filter = (string) ($req->query['f'] ?? 'semua');
        $filter = in_array($filter, ['semua', 'disewa', 'tersedia', 'bermasalah'], true) ? $filter : 'semua';
        $q = mb_substr(trim((string) ($req->query['q'] ?? '')), 0, 60);

        $fleet = $db->query(
            "SELECT
               SUM(status = 'tersedia') AS tersedia,
               SUM(status = 'disewa') AS disewa,
               SUM(status = 'perawatan') AS perawatan,
               COUNT(*) AS total
             FROM units WHERE status <> 'nonaktif'",
        )->fetch() ?: [];

        $totalRenters = (int) $db->query('SELECT COUNT(*) FROM renters WHERE deleted_at IS NULL')->fetchColumn();
        $pendingVerif = (int) $db->query(
            "SELECT COUNT(*) FROM renters WHERE deleted_at IS NULL AND verification IN ('menunggu_verifikasi', 'perlu_cek_manual', 'perlu_perbaikan', 'belum')",
        )->fetchColumn();

        $pendingReq = (int) $db->query(
            "SELECT COUNT(*) FROM rentals WHERE status = 'dipesan'",
        )->fetchColumn();

        $activeRentals = (int) $db->query(
            "SELECT COUNT(*) FROM rentals WHERE status = 'aktif'",
        )->fetchColumn();

        $overdueSt = $db->prepare(
            "SELECT x.id, x.code, x.end_at, u.plate, u.model, COALESCE(r.name, r.code) AS renter_name
             FROM rentals x JOIN units u ON u.id = x.unit_id JOIN renters r ON r.id = x.renter_id
             WHERE x.status = 'aktif' AND x.end_at < ?
             ORDER BY x.end_at ASC LIMIT 10",
        );
        $overdueSt->execute([$nowStr]);
        $overdue = $overdueSt->fetchAll();

        $openAlerts = (int) $db->query('SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL')->fetchColumn();
        $openCritical = (int) $db->query("SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL AND severity = 'kritis'")->fetchColumn();
        $units = $db->query(
            "SELECT u.id, u.plate, u.model, u.status, u.photo_path, x.id AS rental_id, x.end_at, COALESCE(r.name, r.code) AS renter_name,
                    (SELECT COUNT(*) FROM alerts a WHERE a.unit_id = u.id AND a.ack_at IS NULL AND a.severity <> 'info') AS open_alerts
             FROM units u
             LEFT JOIN rentals x ON x.unit_id = u.id AND x.status = 'aktif'
             LEFT JOIN renters r ON r.id = x.renter_id
             WHERE u.status <> 'nonaktif'
             ORDER BY u.code",
        )->fetchAll();
        // Masalah terbuka per jenis, untuk item "Perlu tindakan": plat unik per jenis.
        $problems = ['geofence_exit' => [], 'signal_lost' => [], 'phone_battery_low' => []];
        $probSt = $db->query(
            "SELECT a.type, u.plate FROM alerts a JOIN units u ON u.id = a.unit_id
             WHERE a.ack_at IS NULL AND a.type IN ('geofence_exit', 'signal_lost', 'phone_battery_low')
             ORDER BY a.created_at DESC",
        );
        foreach ($probSt ? $probSt->fetchAll() : [] as $p) {
            $problems[(string) $p['type']][(string) $p['plate']] = true;
        }
        $otherAlerts = (int) $db->query("SELECT COUNT(*) FROM alerts WHERE ack_at IS NULL AND type NOT IN ('geofence_exit', 'signal_lost', 'phone_battery_low')")->fetchColumn();
        $problems = array_map(static fn(array $m): array => array_keys($m), $problems);
        $nikRefill = $this->app->privateData()->renterIdsNeedingNik();
        $recentRenters = (new \MotoGuard\Repo\RenterRepo($db, $this->app->privateData()))->paginate('semua', '', 1, 5)['items'];

        return (new Page($this->app))->render($req, 'pages/home', 'Dashboard Operasional', 'dashboard', [
            'scripts' => ['/assets/js/home.js'],
            'fleet' => array_map('intval', $fleet),
            'totalRenters' => $totalRenters,
            'pendingVerif' => $pendingVerif,
            'pendingReq' => $pendingReq,
            'activeRentals' => $activeRentals,
            'overdue' => $overdue,
            'openAlerts' => $openAlerts,
            'openCritical' => $openCritical,
            'units' => $units,
            'problems' => $problems,
            'otherAlerts' => $otherAlerts,
            'nikRefill' => $nikRefill,
            'filter' => $filter,
            'q' => $q,
            'recentRenters' => $recentRenters,
            'now' => $now,
        ]);
    }

    /** /tentang — penjelasan operasional rental yang jujur (tanpa klaim GPS kendaraan). */
    public function about(Request $req): Response
    {
        $db = $this->app->db();

        return (new Page($this->app))->render($req, 'pages/tentang', 'Tentang', 'tentang', [
            'counts' => [
                'units' => (int) $db->query('SELECT COUNT(*) FROM units')->fetchColumn(),
                'renters' => (int) $db->query('SELECT COUNT(*) FROM renters WHERE deleted_at IS NULL')->fetchColumn(),
                'rentals' => (int) $db->query('SELECT COUNT(*) FROM rentals')->fetchColumn(),
            ],
            'demo' => !App::isProd() && Page::demoMode(),
            'threshold' => \MotoGuard\Rules\RiskScore::BLACKLIST_THRESHOLD,
        ]);
    }

    /** /_ui — etalase komponen, hanya dev. */
    public function ui(Request $req): Response
    {
        if (App::isProd()) {
            throw HttpException::notFound();
        }

        return (new Page($this->app))->render($req, 'pages/ui', 'Komponen UI', '');
    }
}
