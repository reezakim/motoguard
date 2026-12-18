<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Kernel;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\LocationRepo;
use MotoGuard\Repo\RenterRepo;

/**
 * Halaman & API Peta Lokasi Penyewa (admin / petugas berizin `view_precise_location`).
 * Hanya menampilkan lokasi statis cabang rental, lokasi pendaftaran, dan titik rumah penyewa.
 * BUKAN pelacakan motor real-time.
 */
final class AdminLocationController
{
    public function __construct(private App $app) {}

    /** GET /lokasi atau GET /admin/lokasi */
    public function page(Request $req): Response
    {
        $repo = new LocationRepo($this->app->db(), $this->app->clock());
        $branch = $repo->branch();

        return (new Page($this->app))->render($req, 'pages/lokasi', 'Peta Lokasi Penyewa', 'lokasi', [
            'bodyClass' => 'is-map',
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'scripts' => ['/assets/js/admin-location.js'],
            'boot' => [
                'branch' => $branch,
                'tileUrl' => Kernel::tileUrl(),
            ],
        ])->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /**
     * GET /api/admin/locations — koordinat didekripsi hanya setelah role/permission check.
     * Wajib Cache-Control: private, no-store dan dicatat di audit log tanpa PII/koordinat.
     */
    public function index(Request $req): Response
    {
        $status = $req->str('status', 'semua');
        if (!in_array($status, ['semua', 'aktif', 'menunggu'], true)) {
            $status = 'semua';
        }
        $type = $req->str('type', 'semua');
        if (!in_array($type, ['semua', 'registration', 'home', 'phone'], true)) {
            $type = 'semua';
        }
        $q = trim($req->str('q'));
        $limit = max(1, min(200, (int) $req->input('limit', 100)));

        $repo = new LocationRepo($this->app->db(), $this->app->clock());
        $points = $type === 'phone' ? [] : $repo->listForAdmin($status, $type, $q, $limit);
        $phones = in_array($type, ['semua', 'phone'], true) && $status !== 'menunggu' ? $this->phones($q) : [];
        $branch = $repo->branch();

        $actorId = (int) ($req->attrs['user']['id'] ?? 0) ?: null;
        $this->app->audit()->record(
            $actorId,
            'view_locations_map',
            'renter_location',
            null,
            'success',
            sprintf('status=%s;type=%s;count=%d;phones=%d', $status, $type, count($points), count($phones)),
        );

        return Response::json([
            'notice' => 'Lokasi pendaftaran, titik rumah, dan posisi terakhir HP penyewa yang sewanya aktif dan setuju dilacak. Yang terlacak HP, bukan motornya.',
            'branch' => $branch,
            'points' => $points,
            'phones' => $phones,
        ])->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /**
     * Posisi terakhir HP penyewa (Traccar Client) untuk sewa aktif yang dilacak.
     *
     * @return list<array<string, mixed>>
     */
    private function phones(string $q): array
    {
        $rows = $this->app->db()->query(
            "SELECT x.id AS rental_id, x.code AS rental_code, x.end_at, r.id AS renter_id, r.code AS renter_code, r.name,
                    u.plate, u.model, l.lat, l.lng, l.recorded_at, l.battery, l.speed_kmh, l.live_state
             FROM rentals x
             JOIN devices d ON d.rental_id = x.id AND d.kind = 'phone' AND d.revoked_at IS NULL
             JOIN renters r ON r.id = x.renter_id
             JOIN units u ON u.id = x.unit_id
             LEFT JOIN unit_live l ON l.unit_id = x.unit_id
             WHERE x.status = 'aktif'
             ORDER BY x.end_at",
        )->fetchAll();
        $needle = mb_strtolower($q);
        $out = [];
        foreach ($rows as $r) {
            $priv = $this->app->privateData()->find((int) $r['renter_id']);
            $name = is_string($priv['full_name'] ?? null) ? $priv['full_name'] : (string) ($r['name'] ?? $r['renter_code']);
            $hay = mb_strtolower($name . ' ' . $r['renter_code'] . ' ' . $r['plate'] . ' ' . $r['rental_code']);
            if ($needle !== '' && !str_contains($hay, $needle)) {
                continue;
            }
            $out[] = [
                'rental_id' => (int) $r['rental_id'], 'rental_code' => (string) $r['rental_code'],
                'renter_code' => (string) $r['renter_code'], 'renter_name' => $name,
                'plate' => (string) $r['plate'], 'model' => (string) $r['model'],
                'lat' => $r['lat'] !== null ? (float) $r['lat'] : null, 'lng' => $r['lng'] !== null ? (float) $r['lng'] : null,
                'recorded_at' => $r['recorded_at'] !== null ? wib((string) $r['recorded_at'], 'd/m H:i') : null,
                'battery' => $r['battery'] !== null ? (int) $r['battery'] : null,
                'speed_kmh' => (int) ($r['speed_kmh'] ?? 0),
                'signal_lost' => ($r['live_state'] ?? null) === 'sinyal_hilang',
                'end_at' => wib((string) $r['end_at'], 'd/m H:i'),
            ];
        }

        return $out;
    }

    /** PATCH /api/admin/renters/{id}/home-location — koreksi / verifikasi titik rumah oleh petugas berwenang. */
    public function updateHomeLocation(Request $req): Response
    {
        $renterId = (int) $req->param('id');
        $renter = (new RenterRepo($this->app->db()))->find($renterId);
        if ($renter === null) {
            throw HttpException::notFound('Penyewa tidak ditemukan.');
        }

        $reason = mb_substr($req->str('reason'), 0, 300);
        if (mb_strlen($reason) < 5) {
            throw HttpException::validation(['reason' => 'Alasan koreksi/pemeriksaan minimal 5 karakter.']);
        }
        $coords = LocationRepo::validateCoords($req->input('lat'), $req->input('lng'));
        if ($coords === null) {
            throw HttpException::validation(['lat' => 'Koordinat tidak valid.']);
        }
        $verStatus = $req->str('verification_status', 'reviewed');
        if (!in_array($verStatus, ['reviewed', 'rejected', 'unverified'], true)) {
            throw HttpException::validation(['verification_status' => 'Status verifikasi lokasi tidak valid.']);
        }

        $actorId = (int) $req->attrs['user']['id'];
        $repo = new LocationRepo($this->app->db(), $this->app->clock());
        $existing = $repo->currentForRenter($renterId)['home'];
        $address = is_array($req->input('address')) ? $req->input('address') : ($existing['address'] ?? []);

        $locId = $repo->save(
            $renterId,
            'home',
            'admin_pin',
            [
                'lat' => $coords[0],
                'lng' => $coords[1],
                'address' => $address,
                'note' => mb_substr($req->str('note'), 0, 200),
            ],
            null,
            $this->app->clock()->now(),
            $verStatus,
            $actorId,
        );

        $this->app->audit()->record($actorId, 'admin_home_location_updated', 'renter', $renterId, 'success', $reason);

        return Response::json([
            'ok' => true,
            'id' => $locId,
            'source' => 'admin_pin',
            'verification_status' => $verStatus,
        ])->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /** POST /api/admin/branch-location — admin memperbarui lokasi cabang rental. */
    public function updateBranch(Request $req): Response
    {
        $name = mb_substr($req->str('name'), 0, 120);
        $address = mb_substr($req->str('address'), 0, 300);
        $coords = LocationRepo::validateCoords($req->input('lat'), $req->input('lng'));
        $err = [];
        if (mb_strlen($name) < 3) {
            $err['name'] = 'Nama cabang minimal 3 karakter.';
        }
        if (mb_strlen($address) < 5) {
            $err['address'] = 'Alamat cabang minimal 5 karakter.';
        }
        if ($coords === null) {
            $err['lat'] = 'Koordinat cabang tidak valid.';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Data lokasi cabang belum valid.');
        }
        \assert($coords !== null);

        $actorId = (int) $req->attrs['user']['id'];
        (new LocationRepo($this->app->db(), $this->app->clock()))->updateBranch($name, $address, $coords[0], $coords[1], $actorId);
        $this->app->audit()->record($actorId, 'branch_location_updated', 'branch', 1, 'success', 'Lokasi cabang diperbarui');

        return Response::json(['ok' => true, 'branch' => ['name' => $name, 'address' => $address, 'lat' => $coords[0], 'lng' => $coords[1]]]);
    }
}
