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

    private function wantsJson(Request $req): bool
    {
        return str_contains($req->header('accept') ?? '', 'application/json');
    }
}
