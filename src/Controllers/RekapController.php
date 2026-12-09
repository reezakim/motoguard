<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\RiskLabels;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

/**
 * /rekap — ringkasan periode (tanggal WIB, inklusif).
 * Transaksi dihitung menurut tanggal mulai; pendapatan = total transaksi selesai menurut tanggal kembali.
 */
final class RekapController
{
    public const PRESETS = ['7' => '7 hari', '30' => '30 hari', 'bulan' => 'Bulan ini'];
    public const STATUS_LABELS = ['aktif' => 'Aktif', 'telat' => 'Aktif, telat', 'dipesan' => 'Dipesan', 'selesai' => 'Selesai', 'batal' => 'Batal'];

    public function __construct(private App $app) {}

    /** @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable, 2: string} [awal UTC, akhir eksklusif UTC, preset aktif] */
    private function period(Request $req): array
    {
        $tz = new \DateTimeZone('Asia/Jakarta');
        $today = $this->app->clock()->now()->setTimezone($tz)->setTime(0, 0);
        $preset = (string) ($req->query['p'] ?? '');
        $from = (string) ($req->query['from'] ?? '');
        $to = (string) ($req->query['to'] ?? '');
        if ($from !== '' || $to !== '') {
            $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $from, $tz);
            $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $to, $tz);
            if ($a === false || $b === false || $b < $a) {
                throw HttpException::validation(['to' => 'Periode tidak valid: tanggal akhir harus sama atau setelah tanggal awal.']);
            }
            if ($a->diff($b)->days > 366) {
                throw HttpException::validation(['to' => 'Periode maksimal 1 tahun.']);
            }
            $preset = '';
        } else {
            $preset = isset(self::PRESETS[$preset]) ? $preset : '30';
            $b = $today;
            $a = match ($preset) {
                '7' => $today->modify('-6 days'),
                'bulan' => $today->modify('first day of this month'),
                default => $today->modify('-29 days'),
            };
        }
        $utc = new \DateTimeZone('UTC');

        return [$a->setTimezone($utc), $b->modify('+1 day')->setTimezone($utc), $preset];
    }

    /** @return array<string, mixed> */
    public function data(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $db = $this->app->db();
        $f = $from->format('Y-m-d H:i:s');
        $t = $to->format('Y-m-d H:i:s');
        $now = $this->app->clock()->now()->format('Y-m-d H:i:s.v');

        $st = $db->prepare(
            "SELECT CASE WHEN status = 'aktif' AND end_at < ? THEN 'telat' ELSE status END AS s, COUNT(*) n
             FROM rentals WHERE start_at >= ? AND start_at < ? GROUP BY s",
        );
        $st->execute([$now, $f, $t]);
        $byStatus = array_fill_keys(array_keys(self::STATUS_LABELS), 0);
        foreach ($st->fetchAll() as $r) {
            $byStatus[$r['s']] = (int) $r['n'];
        }

        $st = $db->prepare(
            "SELECT COUNT(*) n, COALESCE(SUM(total), 0) total, COALESCE(SUM(base_fee), 0) base, COALESCE(SUM(zone_fee), 0) zone,
                    COALESCE(SUM(late_fee), 0) late, COALESCE(SUM(payment <> 'lunas'), 0) unpaid
             FROM rentals WHERE status = 'selesai' AND returned_at >= ? AND returned_at < ?",
        );
        $st->execute([$f, $t]);
        $rev = array_map('intval', $st->fetch() ?: []);

        // Pendapatan per hari (WIB).
        $st = $db->prepare(
            "SELECT DATE(CONVERT_TZ(returned_at, '+00:00', '+07:00')) d, SUM(total) v
             FROM rentals WHERE status = 'selesai' AND returned_at >= ? AND returned_at < ? GROUP BY d",
        );
        $st->execute([$f, $t]);
        $perDay = array_map('intval', $st->fetchAll(\PDO::FETCH_KEY_PAIR));
        $days = [];
        $tz = new \DateTimeZone('Asia/Jakarta');
        for ($d = $from->setTimezone($tz); $d < $to->setTimezone($tz); $d = $d->modify('+1 day')) {
            $days[] = ['date' => $d->format('Y-m-d'), 'value' => $perDay[$d->format('Y-m-d')] ?? 0];
        }

        $st = $db->prepare('SELECT kind, COUNT(*) n, SUM(points) pts FROM risk_events WHERE created_at >= ? AND created_at < ? GROUP BY kind ORDER BY n DESC, kind');
        $st->execute([$f, $t]);
        $violations = array_map(static fn(array $r): array => [
            'kind' => (string) $r['kind'], 'label' => RiskLabels::label((string) $r['kind']), 'count' => (int) $r['n'], 'points' => (int) $r['pts'],
        ], $st->fetchAll());

        return [
            'from' => $from->format('Y-m-d\TH:i:s\Z'), 'to' => $to->format('Y-m-d\TH:i:s\Z'),
            'transactions' => array_sum($byStatus) - $byStatus['batal'], 'by_status' => $byStatus,
            'revenue' => $rev, 'per_day' => $days, 'violations' => $violations,
        ];
    }

    public function api(Request $req): Response
    {
        [$from, $to] = $this->period($req);

        return Response::json($this->data($from, $to));
    }

    public function page(Request $req): Response
    {
        try {
            [$from, $to, $preset] = $this->period($req);
            $error = null;
        } catch (HttpException $e) {
            [$from, $to, $preset] = $this->period(new Request('GET', '/rekap'));
            $error = $e->fields['to'] ?? $e->getMessage();
        }

        return (new Page($this->app))->render($req, 'pages/rekap', 'Rekap', 'rekap', [
            'd' => $this->data($from, $to), 'preset' => $preset, 'error' => $error,
            'fromLocal' => $from->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d'),
            'toLocal' => $to->modify('-1 day')->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d'),
        ]);
    }
}
