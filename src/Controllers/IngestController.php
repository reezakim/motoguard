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
use MotoGuard\Repo\CommandRepo;
use MotoGuard\Repo\DeviceRepo;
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
            $result = (new Ingestor($this->app->db(), $this->app->clock(), Env::int('OVERSPEED_KMH', 70)))->ingest($packet);
        } catch (InvalidPacket $e) {
            throw new HttpException(400, 'VALIDATION', 'Paket posisi tidak valid', $e->fields);
        } catch (UnknownDevice $e) {
            Log::warn('ingest_unknown_device', ['device' => mb_substr($e->getMessage(), 0, 64), 'ip' => $req->ip]);
            throw HttpException::notFound('Perangkat tidak terdaftar');
        }

        if (!$this->wantsJson($req)) {
            return Response::text('OK'); // klien teks (OsmAnd/Traccar lama) tidak bisa menerima perintah
        }
        $commands = (new CommandRepo($this->app->db()))->takeForDevice($packet->deviceId, $this->app->clock()->now());

        return Response::json(['ok' => true, 'status' => $result->status, 'commands' => $commands]);
    }

    /** POST /ingest/commands/{id}/ack — body/query: device (wajib, pemilik perintah), ok (default true). */
    public function ack(Request $req): Response
    {
        $device = $req->str('device', $req->str('id'));
        $devices = new DeviceRepo($this->app->db());
        if ($device === '' || $devices->find($device) === null) {
            throw HttpException::notFound('Perangkat tidak terdaftar');
        }
        $ok = !in_array(strtolower($req->str('ok', 'true')), ['0', 'false', 'no'], true);
        $cmd = (new CommandRepo($this->app->db()))->ack((int) $req->param('id'), $device, $ok, $this->app->clock()->now());
        if ($cmd === null) {
            throw HttpException::notFound('Perintah tidak ditemukan untuk perangkat ini');
        }
        \MotoGuard\Rules\Engine::applyAck($this->app->db(), $cmd, $this->app->clock()->now());
        Log::info('command_ack', ['command' => $cmd['id'], 'device' => $device, 'status' => $cmd['status']]);

        return Response::json(['ok' => true, 'command' => $cmd]);
    }

    private function wantsJson(Request $req): bool
    {
        return str_contains($req->header('accept') ?? '', 'application/json');
    }
}
