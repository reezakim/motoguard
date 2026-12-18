<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Availability;
use MotoGuard\Domain\Fees;
use MotoGuard\Http\Bulk;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Rental\Returns;
use MotoGuard\Repo\ConsentRepo;
use MotoGuard\Repo\DeviceRepo;
use MotoGuard\Repo\RentalRepo;
use MotoGuard\Repo\RenterRepo;
use MotoGuard\Repo\UnitLiveRepo;
use MotoGuard\Support\Env;
use MotoGuard\Support\Qr;

/** /sewa — transaksi: buat, aktifkan, batal (pengembalian di ReturnController). */
final class RentalController
{
    public const MAX_DAYS = 30;
    public const PAYMENTS = ['belum' => 'Belum bayar', 'sebagian' => 'DP / sebagian', 'lunas' => 'Lunas'];

    public function __construct(private App $app) {}

    private function repo(): RentalRepo
    {
        return new RentalRepo($this->app->db());
    }

    /**
     * R1–R3: alasan penyewa tidak boleh menyewa, atau null jika boleh.
     *
     * @param array<string, mixed> $renter
     */
    public static function blockReason(array $renter): ?string
    {
        return match (true) {
            (bool) $renter['blacklisted'] => 'Ditolak R3: penyewa ada di blacklist.',
            $renter['verification'] === 'ditolak' => 'Ditolak R1: identitas penyewa tidak valid.',
            $renter['verification'] === 'perlu_cek_manual' => 'Perlu cek manual (R1/R2): identitas ganda atau beda dengan NIK. Loloskan dulu di halaman Penyewa.',
            $renter['verification'] !== 'lolos' => 'Penyewa belum diverifikasi.',
            default => null,
        };
    }

    public const STATUS_FILTERS = [
        'semua' => 'Semua status',
        'berjalan' => 'Berjalan (Aktif & Pengajuan)',
        'dipesan' => 'Menunggu / Dipesan',
        'aktif' => 'Aktif',
        'telat' => 'Telat',
        'selesai' => 'Selesai',
        'batal' => 'Batal',
    ];

    public function page(Request $req): Response
    {
        $now = $this->app->clock()->now();
        $rawFilter = (string) ($req->query['status'] ?? $req->query['f'] ?? 'semua');
        $filter = isset(self::STATUS_FILTERS[$rawFilter]) ? $rawFilter : 'semua';
        $q = trim((string) ($req->query['q'] ?? ''));
        $from = trim((string) ($req->query['from'] ?? ''));
        $to = trim((string) ($req->query['to'] ?? ''));
        $pageNum = max(1, (int) ($req->query['page'] ?? 1));
        $id = (int) ($req->query['id'] ?? 0);
        $isNew = ($req->query['baru'] ?? '') === '1';
        $db = $this->app->db();
        $paged = $this->repo()->paginate($filter, $q, $now, $from !== '' ? $from : null, $to !== '' ? $to : null, $pageNum, 15);

        $vars = [
            'rentals' => $paged['items'],
            'totalItems' => $paged['total'],
            'page' => $paged['page'],
            'totalPages' => $paged['total_pages'],
            'counts' => $this->repo()->counts($now),
            'filter' => $filter, 'q' => $q, 'from' => $from, 'to' => $to, 'now' => $now, 'isNew' => $isNew,
            'detail' => $id > 0 ? $this->repo()->find($id) : null,
            'scripts' => ['/assets/js/sewa.js'],
            'tracking' => App::gpsTracking(),
        ];
        if ($vars['detail'] !== null) {
            $vars['estimate'] = self::estimate($vars['detail'], $now);
            $vars += $this->trackingVars($vars['detail']);
            if ($vars['setup'] !== null && is_array($vars['position']) && $vars['position']['lat'] !== null) {
                $wibMidnight = $now->setTimezone(new \DateTimeZone('Asia/Jakarta'))->setTime(0, 0);
                $vars += [
                    'styles' => ['/assets/vendor/leaflet/leaflet.css'],
                    'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
                    'boot' => PageController::mapBoot($this->app),
                    'todayMins' => max(1, min(ReplayController::MAX_MINUTES, intdiv($now->getTimestamp() - $wibMidnight->getTimestamp(), 60) + 1)),
                ];
                $vars['scripts'][] = '/assets/js/sewa-map.js';
            }
            if (($req->query['kembali'] ?? '') === '1' && $vars['detail']['status'] === 'aktif') {
                $vars['ret'] = (new Returns($db))->preview($vars['detail'], $now);
            }
        }
        if ($isNew) {
            $start = Availability::fromLocal((string) ($req->query['start'] ?? '')) ?? $now->setTimestamp(intdiv($now->getTimestamp(), 900) * 900);
            $end = Availability::fromLocal((string) ($req->query['end'] ?? '')) ?? $start->modify('+1 day');
            $vars += [
                'form' => [
                    'renter_id' => (int) ($req->query['renter'] ?? 0), 'unit_id' => (int) ($req->query['unit'] ?? 0),
                    'start' => Availability::toLocal($start), 'end' => Availability::toLocal($end),
                ],
                'renters' => array_map(static fn(array $r): array => $r + ['block' => self::blockReason($r)], (new RenterRepo($db, $this->app->privateData()))->all()),
                'units' => $this->repo()->availability($start, $end > $start ? $end : $start->modify('+1 day'), $now),
            ];
        }

        return (new Page($this->app))->render($req, 'pages/sewa', 'Sewa', 'sewa', $vars);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array{phone: array<string, mixed>|null, position: array<string, mixed>|null, setup: array{url: string, qr: string, whatsapp: string}|null}
     */
    private function trackingVars(array $r): array
    {
        $phone = (new DeviceRepo($this->app->db()))->phoneForRental((int) $r['id']);
        if ($phone === null || $phone['revoked_at'] !== null || $r['status'] !== 'aktif' || !App::gpsTracking()) {
            return ['phone' => $phone, 'position' => null, 'setup' => null];
        }
        $url = rtrim((string) Env::get('APP_URL', ''), '/') . '/ingest/osmand';
        $text = "Pelacakan sewa {$r['code']} (MotoGuard)\n"
            . "1. Pasang aplikasi Traccar Client.\n"
            . "2. Server URL: {$url}\n"
            . "3. Device identifier: {$phone['id']}\n"
            . '4. Akurasi High, interval 30 detik, heartbeat 300 detik, izin lokasi "Selalu", matikan optimasi baterai.';

        return [
            'phone' => $phone,
            'position' => (new UnitLiveRepo($this->app->db()))->find((int) $r['unit_id']),
            'setup' => [
                'url' => $url,
                'qr' => Qr::svg($url . '?' . http_build_query(['id' => $phone['id'], 'interval' => 30, 'accuracy' => 'high', 'heartbeat' => 300]), 'Kode QR pengaturan Traccar Client'),
                'whatsapp' => 'https://wa.me/?text=' . rawurlencode($text),
            ],
        ];
    }

    public function index(Request $req): Response
    {
        $f = (string) ($req->query['f'] ?? 'berjalan');

        return Response::json(['rentals' => $this->repo()->list(isset(RentalRepo::FILTERS[$f]) ? $f : 'berjalan', '', $this->app->clock()->now())]);
    }

    public function create(Request $req): Response
    {
        $now = $this->app->clock()->now();
        $db = $this->app->db();
        $err = [];
        $start = Availability::fromLocal($req->str('start'));
        $end = Availability::fromLocal($req->str('end'));
        if ($start === null) {
            $err['start'] = 'Isi waktu mulai.';
        } elseif ($start < $now->modify('-15 minutes')) {
            $err['start'] = 'Waktu mulai sudah lewat. Pakai waktu sekarang atau nanti.';
        }
        if ($end === null) {
            $err['end'] = 'Isi waktu kembali.';
        } elseif ($start !== null && $end <= $start) {
            $err['end'] = 'Waktu kembali harus setelah waktu mulai.';
        } elseif ($start !== null && Fees::days($start, $end) > self::MAX_DAYS) {
            $err['end'] = 'Maksimal ' . self::MAX_DAYS . ' hari per transaksi.';
        }

        $renter = (new RenterRepo($db, $this->app->privateData()))->find((int) $req->input('renter_id', 0));
        if ($renter === null) {
            $err['renter_id'] = 'Pilih penyewa.';
        } elseif (($why = self::blockReason($renter)) !== null) {
            $err['renter_id'] = $why;
        }

        $st = $db->prepare('SELECT * FROM units WHERE id = ?');
        $st->execute([(int) $req->input('unit_id', 0)]);
        $unit = $st->fetch() ?: null;
        if ($unit === null) {
            $err['unit_id'] = 'Pilih unit.';
        } elseif (in_array($unit['status'], ['perawatan', 'nonaktif'], true)) {
            $err['unit_id'] = "Unit {$unit['plate']} sedang {$unit['status']}.";
        } elseif ($start !== null && $end !== null && $end > $start) {
            $c = Availability::conflicts($this->repo()->blocking($start, $end, (int) $unit['id']), $start, $end, $now);
            if ($c !== []) {
                $err['unit_id'] = "Bentrok dengan {$c[0]['code']} ({$c[0]['renter']}). Pilih unit atau waktu lain.";
            }
        }
        // Zona geofence tidak wajib karena tidak ada GPS kendaraan pada alur operasional.
        $zoneId = (int) $req->input('zone_id', 0);
        $validZoneId = null;
        if ($zoneId > 0) {
            $zone = $db->prepare("SELECT id FROM zones WHERE id = ? AND kind = 'izin'");
            $zone->execute([$zoneId]);
            if ($zone->fetchColumn() !== false) {
                $validZoneId = $zoneId;
            }
        }
        $payment = $req->str('payment', 'belum');
        if (!isset(self::PAYMENTS[$payment])) {
            $err['payment'] = 'Pilih status pembayaran.';
        }
        $activate = filter_var($req->input('activate', false), FILTER_VALIDATE_BOOL);
        $track = filter_var($req->input('track', false), FILTER_VALIDATE_BOOL);
        if ($track && !App::gpsTracking()) {
            $err['track'] = 'Pelacakan HP sedang dimatikan di server ini.';
        } elseif ($track && !$activate) {
            $err['track'] = 'Pelacakan baru dimulai saat unit diserahkan. Centang serah terima, atau aktifkan nanti.';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Sewa belum bisa disimpan. Periksa isian yang ditandai.');
        }
        \assert($start !== null && $end !== null && $unit !== null && $renter !== null);

        $base = Fees::base($start, $end, (int) $unit['daily_rate']);
        $code = $this->repo()->nextCode($now);
        $handoverLoc = mb_substr($req->str('handover_location'), 0, 255);
        $actorId = is_int($this->app->auth()->user()['id'] ?? null) ? $this->app->auth()->user()['id'] : null;
        $db->prepare(
            'INSERT INTO rentals (code, unit_id, renter_id, zone_id, start_at, end_at, status, payment, daily_rate, base_fee, total, created_by, handover_location, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $code, $unit['id'], $renter['id'], $validZoneId, self::ts($start), self::ts($end), 'dipesan', $payment,
            $unit['daily_rate'], $base, $base, $actorId, $handoverLoc !== '' ? $handoverLoc : null, self::ts($now),
        ]);
        $id = (int) $db->lastInsertId();
        if ($activate) {
            $this->doActivate($id, $actorId, $handoverLoc !== '' ? $handoverLoc : null, $track);
        }

        return Response::json(['ok' => true, 'id' => $id, 'code' => $code, 'base_fee' => $base], 201);
    }

    public function activate(Request $req): Response
    {
        $actorId = is_int($this->app->auth()->user()['id'] ?? null) ? $this->app->auth()->user()['id'] : null;
        $handoverLoc = mb_substr($req->str('handover_location'), 0, 255);
        $track = filter_var($req->input('track', false), FILTER_VALIDATE_BOOL);
        if ($track && !App::gpsTracking()) {
            throw HttpException::validation(['track' => 'Pelacakan HP sedang dimatikan di server ini.']);
        }
        $this->doActivate((int) $req->param('id'), $actorId, $handoverLoc !== '' ? $handoverLoc : null, $track);

        return Response::json(['ok' => true, 'id' => (int) $req->param('id')]);
    }

    public function cancel(Request $req): Response
    {
        $r = $this->repo()->find((int) $req->param('id')) ?? throw HttpException::notFound('Transaksi tidak ditemukan');
        if ($r['status'] !== 'dipesan') {
            throw HttpException::conflict($r['status'] === 'aktif' ? 'Sewa sudah berjalan. Gunakan pengembalian.' : 'Transaksi sudah ' . $r['status'] . '.');
        }
        $this->app->db()->prepare("UPDATE rentals SET status = 'batal', base_fee = 0, total = 0 WHERE id = ?")->execute([$r['id']]);
        (new DeviceRepo($this->app->db()))->revokeForRental((int) $r['id'], $this->app->clock()->now());
        $actorId = is_int($this->app->auth()->user()['id'] ?? null) ? $this->app->auth()->user()['id'] : null;
        $this->app->audit()->record($actorId, 'rental_cancelled', 'rental', $r['id'], 'success', null);

        return Response::json(['ok' => true, 'id' => (int) $r['id']]);
    }

    /** Hapus satu transaksi non-aktif. Admin + konfirmasi ulang; wajib mengetik kode transaksi. */
    public function delete(Request $req): Response
    {
        $r = $this->repo()->find((int) $req->param('id')) ?? throw HttpException::notFound('Transaksi tidak ditemukan');
        if (strtoupper($req->str('confirm')) !== (string) $r['code']) {
            throw HttpException::validation(['confirm' => "Ketik {$r['code']} persis untuk menghapus."]);
        }

        return Response::json(['ok' => true, 'id' => (int) $r['id']] + $this->deleteOne($r, (int) $req->attrs['user']['id']));
    }

    public function bulkDelete(Request $req): Response
    {
        $ids = Bulk::ids($req);
        Bulk::confirmDelete($req);
        $actor = (int) $req->attrs['user']['id'];

        return Bulk::run(
            $ids,
            function (int $id) use ($actor): array {
                $r = $this->repo()->find($id) ?? throw HttpException::notFound('Sudah tidak ada.');

                return ['label' => (string) $r['code'], 'result' => 'dihapus'] + $this->deleteOne($r, $actor);
            },
            fn(int $id): string => (string) ($this->repo()->find($id)['code'] ?? "#{$id}"),
        );
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array{positions: int, alerts: int}
     */
    private function deleteOne(array $r, int $actor): array
    {
        if ($r['status'] === 'aktif') {
            throw HttpException::conflict('Sewa sedang berjalan. Tandai kembali dulu, baru bisa dihapus.');
        }
        $res = $this->repo()->delete((int) $r['id']);
        $this->app->audit()->record($actor, 'rental_deleted', 'rental', (int) $r['id'], 'success', sprintf(
            'code=%s;status=%s;positions=%d;alerts=%d',
            $r['code'],
            $r['status'],
            $res['positions'],
            $res['alerts'],
        ));

        return $res;
    }

    /** Pratinjau biaya pengembalian operasional non-GPS (waktu, status bayar, kondisi, biaya tambahan manual). */
    public function returnPreview(Request $req): Response
    {
        [$r, $at, $payment, $extraFee, , $condition] = $this->returnInput($req, false);

        return Response::json((new Returns($this->app->db()))->preview($r, $at, $payment, $extraFee, $condition));
    }

    /** Pengembalian: hitung biaya akhir, kondisi unit, biaya tambahan manual beralasan, unit → tersedia/perawatan, risk_events (R6). */
    public function return(Request $req): Response
    {
        [$r, $at, $payment, $extraFee, $extraReason, $condition, $returnNote] = $this->returnInput($req, true);
        $actorId = is_int($this->app->auth()->user()['id'] ?? null) ? $this->app->auth()->user()['id'] : null;
        $res = (new Returns($this->app->db()))->complete($r, $at, $payment, $extraFee, $extraReason, $actorId, $condition, $returnNote, $this->app->clock()->now());
        $this->app->audit()->record($actorId, 'rental_returned', 'rental', $r['id'], 'success', "condition={$condition};extra_fee={$extraFee}");

        return Response::json(['ok' => true, 'id' => (int) $r['id']] + $res);
    }

    /** @return array{0: array<string, mixed>, 1: \DateTimeImmutable, 2: string, 3: int, 4: ?string, 5: string, 6: ?string} */
    private function returnInput(Request $req, bool $requireReason): array
    {
        $r = $this->repo()->find((int) $req->param('id')) ?? throw HttpException::notFound('Transaksi tidak ditemukan');
        if ($r['status'] !== 'aktif') {
            throw HttpException::conflict('Hanya sewa aktif yang bisa dikembalikan.');
        }
        $now = $this->app->clock()->now();
        $raw = $req->str('returned_at', (string) ($req->query['at'] ?? ''));
        $at = $raw === '' ? $now : Availability::fromLocal($raw);
        $err = [];
        if ($at === null) {
            $err['returned_at'] = 'Waktu kembali tidak valid.';
        } elseif ($at > $now->modify('+5 minutes')) {
            $err['returned_at'] = 'Waktu kembali tidak boleh di masa depan.';
        } elseif ($at < self::utc((string) $r['start_at'])) {
            $err['returned_at'] = 'Waktu kembali sebelum sewa dimulai.';
        }
        $payment = $req->str('payment', (string) ($req->query['payment'] ?? 'lunas'));
        if (!isset(self::PAYMENTS[$payment])) {
            $err['payment'] = 'Pilih status pembayaran.';
        }
        $extraRaw = $req->str('extra_fee', (string) ($req->query['extra_fee'] ?? '0'));
        $extraFee = ctype_digit($extraRaw) ? (int) $extraRaw : -1;
        if ($extraFee < 0 || $extraFee > 50000000) {
            $err['extra_fee'] = 'Biaya tambahan harus berupa angka rupiah valid.';
            $extraFee = 0;
        }
        $extraReason = mb_substr($req->str('extra_fee_reason'), 0, 500);
        if ($requireReason && $extraFee > 0 && mb_strlen($extraReason) < 5) {
            $err['extra_fee_reason'] = 'Biaya tambahan manual wajib disertai alasan minimal 5 karakter.';
        }
        $condition = $req->str('return_condition', (string) ($req->query['return_condition'] ?? 'baik'));
        if (!isset(Returns::CONDITIONS[$condition])) {
            $err['return_condition'] = 'Pilih kondisi pengembalian motor yang valid.';
        }
        $returnNote = mb_substr($req->str('return_note'), 0, 500);
        if ($err !== []) {
            throw HttpException::validation($err, 'Periksa data pengembalian.');
        }
        \assert($at !== null);

        return [$r, min($at, $now), $payment, $extraFee, $extraReason !== '' ? $extraReason : null, $condition, $returnNote !== '' ? $returnNote : null];
    }

    /** dipesan → aktif; unit → disewa; catat petugas & waktu serah terima. */
    private function doActivate(int $id, ?int $actorId = null, ?string $handoverLoc = null, bool $track = false): void
    {
        $db = $this->app->db();
        $now = $this->app->clock()->now();
        $r = $this->repo()->find($id) ?? throw HttpException::notFound('Transaksi tidak ditemukan');
        if ($r['status'] !== 'dipesan') {
            throw HttpException::conflict('Hanya transaksi berstatus dipesan yang bisa diaktifkan.');
        }
        if (($why = self::blockReason($r)) !== null) {
            throw HttpException::conflict($why);
        }
        if (self::utc((string) $r['start_at']) > $now->modify('+2 hours')) {
            throw HttpException::conflict('Sewa baru bisa diaktifkan paling cepat 2 jam sebelum jadwal mulai.');
        }
        $busy = $db->prepare("SELECT code FROM rentals WHERE unit_id = ? AND status = 'aktif' AND id <> ?");
        $busy->execute([$r['unit_id'], $id]);
        if (($other = $busy->fetchColumn()) !== false) {
            throw HttpException::conflict("Unit {$r['plate']} masih dipakai {$other}. Selesaikan pengembalian dulu.");
        }
        // Serah terima lebih awal (≤ 2 jam) gratis: hari sewa tetap dihitung dari jadwal.
        $start = min(self::utc((string) $r['start_at']), $now);
        $nowTs = self::ts($now);
        $db->beginTransaction();
        $db->prepare(
            "UPDATE rentals SET status = 'aktif', start_at = ?, handover_by = ?, handover_at = ?, handover_location = COALESCE(?, handover_location) WHERE id = ?",
        )->execute([self::ts($start), $actorId, $nowTs, $handoverLoc, $id]);
        $db->prepare("UPDATE units SET status = 'disewa' WHERE id = ?")->execute([$r['unit_id']]);
        if ($track) {
            (new DeviceRepo($db))->createPhone((int) $r['unit_id'], $id, $now);
            // Tanpa zona, aturan keluar zona tidak pernah jalan: pakai zona izin bawaan bila ada.
            $db->prepare("UPDATE rentals SET zone_id = (SELECT id FROM zones WHERE is_default = 1 AND kind = 'izin' LIMIT 1) WHERE id = ? AND zone_id IS NULL")
                ->execute([$id]);
            (new ConsentRepo($db, $this->app->clock()))->record((int) $r['renter_id'], 'phone_tracking', null, $id, $actorId);
        }
        $db->commit();
        $this->app->audit()->record($actorId, 'rental_activated', 'rental', $id, 'success', "unit_id={$r['unit_id']}");
    }

    /**
     * Estimasi biaya berjalan untuk transaksi aktif (non-GPS: dasar + keterlambatan + biaya tambahan manual).
     *
     * @param array<string, mixed> $r
     *
     * @return array{base: int, zone: int, late: int, late_hours: int, extra_fee: int, total: int, final: bool}
     */
    public static function estimate(array $r, \DateTimeImmutable $now): array
    {
        if ($r['status'] === 'selesai' || $r['status'] === 'batal') {
            return [
                'base' => (int) $r['base_fee'],
                'zone' => (int) ($r['zone_fee'] ?? 0),
                'late' => (int) $r['late_fee'],
                'late_hours' => $r['returned_at'] !== null ? Fees::lateHours(self::utc((string) $r['end_at']), self::utc((string) $r['returned_at'])) : 0,
                'extra_fee' => (int) ($r['extra_fee'] ?? 0),
                'total' => (int) $r['total'],
                'final' => true,
            ];
        }
        $base = (int) $r['base_fee'];
        $late = $r['status'] === 'aktif' ? Fees::late(self::utc((string) $r['end_at']), $now, (int) $r['daily_rate']) : 0;
        $extra = (int) ($r['extra_fee'] ?? 0);

        return [
            'base' => $base,
            'zone' => 0,
            'late' => $late,
            'late_hours' => $r['status'] === 'aktif' ? Fees::lateHours(self::utc((string) $r['end_at']), $now) : 0,
            'extra_fee' => $extra,
            'total' => $base + $late + $extra,
            'final' => false,
        ];
    }

    public static function utc(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    private static function ts(\DateTimeImmutable $t): string
    {
        return $t->format('Y-m-d H:i:s.v');
    }
}
