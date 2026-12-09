<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Availability;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\RentalRepo;

/** /ketersediaan — cari unit kosong di rentang waktu + timeline 7 hari. */
final class AvailabilityController
{
    public const DAYS = 7;

    public function __construct(private App $app) {}

    /** @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: array<string, string>} */
    private function range(Request $req): array
    {
        $now = $this->app->clock()->now();
        $err = [];
        $s = (string) ($req->query['start'] ?? '');
        $e = (string) ($req->query['end'] ?? '');
        // Default: jam berikutnya s.d. +1 hari.
        $start = $s !== '' ? Availability::fromLocal($s) : $now->setTime((int) $now->format('H'), 0)->modify('+1 hour');
        $end = $e !== '' ? Availability::fromLocal($e) : $start?->modify('+1 day');
        if ($start === null) {
            $err['start'] = 'Tanggal mulai tidak valid.';
        }
        if ($end === null) {
            $err['end'] = 'Tanggal selesai tidak valid.';
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $err['end'] = 'Selesai harus setelah mulai.';
        }
        $start ??= $now;
        $end = $end !== null && $end > $start ? $end : $start->modify('+1 day');

        return [$start, $end, $err];
    }

    public function api(Request $req): Response
    {
        [$start, $end, $err] = $this->range($req);
        if ($err !== []) {
            throw HttpException::validation($err, 'Rentang waktu tidak valid.');
        }
        $units = (new RentalRepo($this->app->db()))->availability($start, $end, $this->app->clock()->now());

        return Response::json([
            'start' => $start->format('Y-m-d\TH:i:s\Z'), 'end' => $end->format('Y-m-d\TH:i:s\Z'),
            'available' => count(array_filter($units, static fn(array $u): bool => $u['available'])),
            'units' => $units,
        ]);
    }

    public function page(Request $req): Response
    {
        [$start, $end, $err] = $this->range($req);
        $now = $this->app->clock()->now();
        $repo = new RentalRepo($this->app->db());
        $units = $repo->availability($start, $end, $now);

        // Timeline: 7 hari mulai tengah malam WIB hari mulai.
        $tz = new \DateTimeZone('Asia/Jakarta');
        $from = $start->setTimezone($tz)->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $to = $from->modify('+' . self::DAYS . ' days');
        $bars = [];
        foreach ($repo->blocking($from, $to) as $r) {
            // Telat: batang digambar sampai sekarang (kapan kembali belum diketahui).
            $late = Availability::isLate($r['status'], $r['end_at'], $now);
            $bars[$r['unit_id']][] = $r + ['late' => $late, 'draw_end' => $late ? $now : $r['end_at']];
        }

        return (new Page($this->app))->render($req, 'pages/ketersediaan', 'Ketersediaan', 'ketersediaan', [
            'units' => $units, 'start' => $start, 'end' => $end, 'errors' => $err,
            'from' => $from, 'to' => $to, 'bars' => $bars, 'now' => $now,
        ]);
    }
}
