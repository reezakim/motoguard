<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Ingest\InvalidPacket;
use MotoGuard\Domain\Ingest\OsmandParser;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Ingest\Ingestor;
use MotoGuard\Ingest\UnknownDevice;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;

/** /ingest/* — tanpa sesi & CSRF; identitas = device id terdaftar. */
final class IngestController
{
    public function __construct(private App $app) {}

    public function osmand(Request $req): Response
    {
        $params = $req->query + $req->body;
        if ($this->isBrowserVisit($req, $params)) {
            $id = mb_substr(preg_replace('/[^A-Za-z0-9_.-]/', '', (string) ($params['id'] ?? '')) ?? '', 0, 64);

            return Response::html($this->app->view()->render('pages/ingest-help', [
                'title' => 'Pengaturan Traccar Client',
                'csrf' => '',
                'bare' => true,
                'serverUrl' => rtrim((string) Env::get('APP_URL', ''), '/') . '/ingest/osmand',
                'deviceId' => $id,
            ]));
        }
        if ($req->body === [] && str_starts_with(ltrim($req->rawBody), '{')) {
            $json = json_decode($req->rawBody, true);
            $params = (is_array($json) ? $json : []) + $req->query;
        }
        try {
            $packet = OsmandParser::parse($params, $this->app->clock()->now());
            $result = (new Ingestor($this->app->db(), $this->app->clock(), Env::int('OVERSPEED_KMH', 70), App::demoSim()))->ingest($packet);
        } catch (InvalidPacket $e) {
            throw new HttpException(400, 'VALIDATION', 'Paket posisi tidak valid', $e->fields);
        } catch (UnknownDevice $e) {
            Log::warn('ingest_unknown_device', ['device' => mb_substr($e->getMessage(), 0, 64), 'ip' => $req->ip]);
            throw HttpException::notFound('Perangkat tidak terdaftar');
        }

        if (!$this->wantsJson($req)) {
            return Response::text('OK'); // klien teks (OsmAnd/Traccar lama)
        }

        return Response::json(['ok' => true, 'status' => $result->status]);
    }

    /**
     * QR pengaturan dipindai kamera biasa → browser membuka alamat ini tanpa posisi. Tampilkan petunjuk, bukan JSON error.
     *
     * @param array<string, mixed> $params
     */
    private function isBrowserVisit(Request $req, array $params): bool
    {
        return $req->method === 'GET'
            && !isset($params['lat'], $params['lon'])
            && !isset($params['location'])
            && str_contains($req->header('accept') ?? '', 'text/html');
    }

    private function wantsJson(Request $req): bool
    {
        return str_contains($req->header('accept') ?? '', 'application/json');
    }
}
