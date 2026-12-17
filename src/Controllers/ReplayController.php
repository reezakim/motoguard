<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

/** Replay rute: jejak posisi + titik kejadian alert dalam rentang waktu. */
final class ReplayController
{
    public const MAX_POINTS = 4000;
    public const MAX_MINUTES = 24 * 60;

    public function __construct(private App $app) {}

    /** @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} */
    private function range(Request $req): array
    {
        $utc = new \DateTimeZone('UTC');
        $toRaw = (string) ($req->query['to'] ?? '');
        $to = $toRaw !== '' ? (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $toRaw, $utc) ?: null) : $this->app->clock()->now();
        if ($to === null) {
            throw HttpException::validation(['to' => 'Format waktu: 2026-12-09T08:00:00Z']);
        }
        $mins = (int) ($req->query['mins'] ?? 30);
        if ($mins < 1 || $mins > self::MAX_MINUTES) {
            throw HttpException::validation(['mins' => 'Rentang 1 menit s.d. 24 jam.']);
        }

        return [$to->modify("-{$mins} minutes"), $to];
    }

    /** GET /api/units/{id}/track?to=ISO&mins=30 */
    public function track(Request $req): Response
    {
        $unitId = (int) $req->param('id');
        $db = $this->app->db();
        $u = $db->prepare('SELECT id, code, plate, model FROM units WHERE id = ?');
        $u->execute([$unitId]);
        $unit = $u->fetch() ?: throw HttpException::notFound('Unit tidak ditemukan');
        [$from, $to] = $this->range($req);
        $f = $from->format('Y-m-d H:i:s.v');
        $t = $to->format('Y-m-d H:i:s.v');

        // Selagi ada HP penyewa yang aktif, jejaknya tidak boleh tercampur jejak penyewa sebelumnya di unit ini.
        $phone = $db->prepare("SELECT id FROM devices WHERE unit_id = ? AND kind = 'phone' AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 1");
        $phone->execute([$unitId]);
        $deviceId = $phone->fetchColumn();

        $st = $db->prepare(
            "SELECT UNIX_TIMESTAMP(recorded_at) * 1000 AS t, lat, lng, speed_kmh, heading FROM positions
             WHERE unit_id = ? AND recorded_at BETWEEN ? AND ? AND JSON_EXTRACT(COALESCE(attrs, '{}'), '$.outlier') IS NULL
             AND (? IS NULL OR device_id = ?) ORDER BY recorded_at",
        );
        $active = $deviceId === false ? null : $deviceId;
        $st->execute([$unitId, $f, $t, $active, $active]);
        $rows = $st->fetchAll(\PDO::FETCH_NUM);
        $step = max(1, (int) ceil(count($rows) / self::MAX_POINTS));
        $points = [];
        foreach ($rows as $i => $r) {
            if ($i % $step === 0 || $i === count($rows) - 1) {
                $points[] = [(int) round((float) $r[0]), (float) $r[1], (float) $r[2], (int) $r[3], (int) $r[4]];
            }
        }

        $ev = $db->prepare(
            "SELECT id, type, severity, message, UNIX_TIMESTAMP(created_at) * 1000 AS t,
                    JSON_EXTRACT(data, '$.lat') AS lat, JSON_EXTRACT(data, '$.lng') AS lng
             FROM alerts WHERE unit_id = ? AND created_at BETWEEN ? AND ? ORDER BY created_at",
        );
        $ev->execute([$unitId, $f, $t]);
        $events = array_map(static fn(array $a): array => [
            'id' => (int) $a['id'], 'type' => (string) $a['type'], 'severity' => (string) $a['severity'], 'message' => (string) $a['message'],
            't' => (int) round((float) $a['t']),
            'lat' => is_numeric($a['lat']) ? (float) $a['lat'] : null, 'lng' => is_numeric($a['lng']) ? (float) $a['lng'] : null,
        ], $ev->fetchAll());

        return Response::json([
            'unit' => ['id' => (int) $unit['id'], 'plate' => $unit['plate'], 'model' => $unit['model']],
            'from' => $from->format('Y-m-d\TH:i:s\Z'), 'to' => $to->format('Y-m-d\TH:i:s\Z'),
            'points' => $points, 'events' => $events, 'fields' => ['t', 'lat', 'lng', 'speed_kmh', 'heading'],
        ]);
    }

    /** /replay?unit=ID&to=ISO&mins=30 */
    public function page(Request $req): Response
    {
        $unitId = (int) ($req->query['unit'] ?? 0);
        $st = $this->app->db()->prepare('SELECT id, plate, model FROM units WHERE id = ?');
        $st->execute([$unitId]);
        $unit = $st->fetch() ?: null;
        $units = $this->app->db()->query("SELECT id, plate, model FROM units WHERE status <> 'nonaktif' ORDER BY code")->fetchAll();

        return (new Page($this->app))->render($req, 'pages/replay', 'Replay rute', 'peta', [
            'bodyClass' => 'is-map',
            'unit' => $unit, 'units' => $units,
            'to' => (string) ($req->query['to'] ?? ''), 'mins' => (int) ($req->query['mins'] ?? 30),
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'scripts' => ['/assets/js/replay-page.js'],
            'boot' => PageController::mapBoot($this->app),
        ]);
    }
}
