<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Availability;
use MotoGuard\Domain\Fees;
use MotoGuard\Domain\Phone;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\RentalRepo;
use MotoGuard\Repo\RenterRepo;
use MotoGuard\Support\Log;

/**
 * Portal Penyewa: semua aksi terikat ketat ke `$req->attrs['renter_id']` dari sesi.
 * Input `renter_id` dari klien tidak pernah dipakai untuk otorisasi.
 */
final class CustomerPortalController
{
    public const MAX_DAYS = 30;

    public function __construct(private App $app) {}

    private function renterId(Request $req): int
    {
        $id = $req->attrs['renter_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            throw HttpException::forbidden('Profil penyewa tidak terhubung ke sesi Anda.');
        }

        return $id;
    }

    /** @return array<string, mixed> */
    private function loadRenter(Request $req): array
    {
        $id = $this->renterId($req);
        $r = (new RenterRepo($this->app->db(), $this->app->privateData()))->find($id);
        if ($r === null) {
            throw HttpException::forbidden('Profil penyewa tidak ditemukan.');
        }

        return $r;
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    public static function safeProfile(array $r, string $email): array
    {
        $status = CustomerAuthController::publicStatus((string) $r['verification']);
        $blacklisted = (bool) ($r['blacklisted'] ?? false);
        if ($blacklisted) {
            $status = 'ditolak';
        }
        $defaultMsg = match ($status) {
            'disetujui' => 'Identitas Anda telah disetujui petugas. Anda dapat mengajukan penyewaan motor.',
            'perlu_perbaikan' => 'Beberapa data atau dokumen perlu diperbaiki sebelum pengajuan disetujui.',
            'ditolak' => 'Pendaftaran tidak dapat disetujui. Hubungi admin rental untuk informasi lebih lanjut.',
            default => 'Data Anda sedang menunggu pemeriksaan manual oleh petugas rental.',
        };

        return [
            'code' => (string) $r['code'],
            'name' => (string) $r['name'],
            'email' => $email,
            'nik_masked' => (string) $r['nik_masked'],
            'phone_masked' => (string) $r['phone_masked'],
            'gender' => (string) $r['gender'],
            'birth_date' => (string) $r['birth_date'],
            'sim_valid_until' => $r['sim_valid_until'],
            'verification_status' => $status,
            'verification_message' => ($r['customer_note'] ?? '') !== '' ? (string) $r['customer_note'] : $defaultMsg,
            'can_request_rental' => $r['verification'] === 'lolos' && !$blacklisted,
            'created_at' => (string) $r['created_at'],
        ];
    }

    /** GET /customer — ringkasan & status verifikasi penyewa. */
    public function dashboard(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];
        $profile = self::safeProfile($renter, (string) $user['email']);
        $rentals = $this->ownRentals((int) $renter['id']);

        return (new Page($this->app))->renderCustomer($req, 'pages/customer/dashboard', 'Portal Penyewa', 'ringkasan', [
            'profile' => $profile,
            'rentals' => $rentals,
            'scripts' => ['/assets/js/customer.js'],
        ]);
    }

    /** GET /customer/profil — profil sendiri, dokumen, dan lokasi. */
    public function profilePage(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];
        $locRepo = new \MotoGuard\Repo\LocationRepo($this->app->db(), $this->app->clock());
        $branch = $locRepo->branch();

        return (new Page($this->app))->renderCustomer($req, 'pages/customer/profil', 'Profil & Lokasi Penyewa', 'profil', [
            'profile' => self::safeProfile($renter, (string) $user['email']),
            'locations' => $locRepo->currentForRenter((int) $renter['id']),
            'branch' => $branch,
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'scripts' => ['/assets/js/customer.js', '/assets/js/customer-location.js'],
            'boot' => [
                'branch' => $branch,
                'tileUrl' => \MotoGuard\Http\Kernel::tileUrl(),
            ],
        ])->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /** GET /customer/katalog — katalog motor dan form pengajuan sewa. */
    public function catalogPage(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];
        $now = $this->app->clock()->now();
        $start = Availability::fromLocal((string) ($req->query['start'] ?? '')) ?? $now->setTime((int) $now->format('H'), 0)->modify('+1 hour');
        $end = Availability::fromLocal((string) ($req->query['end'] ?? '')) ?? $start->modify('+1 day');
        if ($end <= $start) {
            $end = $start->modify('+1 day');
        }

        return (new Page($this->app))->renderCustomer($req, 'pages/customer/katalog', 'Katalog Motor', 'katalog', [
            'profile' => self::safeProfile($renter, (string) $user['email']),
            'units' => $this->publicCatalog($start, $end),
            'startLocal' => Availability::toLocal($start),
            'endLocal' => Availability::toLocal($end),
            'scripts' => ['/assets/js/customer.js'],
        ]);
    }

    /** GET /customer/riwayat — daftar pengajuan dan riwayat sewa milik sendiri. */
    public function historyPage(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];

        return (new Page($this->app))->renderCustomer($req, 'pages/customer/riwayat', 'Riwayat Sewa', 'riwayat', [
            'profile' => self::safeProfile($renter, (string) $user['email']),
            'rentals' => $this->ownRentals((int) $renter['id']),
            'now' => $this->app->clock()->now(),
            'scripts' => ['/assets/js/customer.js'],
        ]);
    }

    /** GET /api/customer/profile */
    public function profile(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];

        return Response::json(['profile' => self::safeProfile($renter, (string) $user['email'])]);
    }

    /** PATCH/POST /api/customer/profile — hanya mengubah field profil yang diizinkan milik sendiri. */
    public function updateProfile(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $user = $req->attrs['user'];
        $renterId = (int) $renter['id'];

        $err = [];
        $name = $req->input('name') !== null ? (string) preg_replace('/\s+/', ' ', $req->str('name')) : (string) $renter['name'];
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $err['name'] = 'Nama lengkap harus 3–120 karakter.';
        }

        $phoneHmac = (string) $renter['phone_hmac'];
        $phoneMasked = (string) $renter['phone_masked'];
        $phonePlain = is_string($renter['phone_decrypted'] ?? null) ? $renter['phone_decrypted'] : null;
        if ($req->input('phone') !== null && $req->str('phone') !== '') {
            $phone = Phone::normalize($req->str('phone'));
            if (preg_match('/^628\d{7,11}$/', $phone) !== 1) {
                $err['phone'] = 'No HP diawali 08, 10–13 digit.';
            } else {
                $key = $this->app->appKey();
                $phoneHmac = Phone::hmac($phone, $key);
                $phoneMasked = Phone::mask($phone);
                $phonePlain = $phone;
            }
        }

        $simValid = $renter['sim_valid_until'];
        if ($req->input('sim_valid_until') !== null) {
            $rawSim = $req->str('sim_valid_until');
            if ($rawSim === '') {
                $simValid = null;
            } else {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $rawSim);
                if ($d === false) {
                    $err['sim_valid_until'] = 'Tanggal berlaku SIM tidak valid.';
                } elseif ($d < $this->app->clock()->now()->setTime(0, 0)) {
                    $err['sim_valid_until'] = 'Masa berlaku SIM C sudah habis.';
                } else {
                    $simValid = $rawSim;
                }
            }
        }

        if ($err !== []) {
            throw HttpException::validation($err, 'Periksa kembali data profil Anda.');
        }

        $db = $this->app->db();
        $db->beginTransaction();
        try {
            $db->prepare(
                'UPDATE renters SET name = NULL, phone_hmac = ?, phone_masked = ?, sim_valid_until = ? WHERE id = ?',
            )->execute([$phoneHmac, $phoneMasked, $simValid, $renterId]);
            $this->app->privateData()->upsert($renterId, [
                'full_name' => $name,
                'birth_date' => (string) ($renter['birth_date'] ?? ''),
                'gender' => (string) ($renter['gender'] ?? ''),
                'phone_number' => $phonePlain,
            ]);
            $db->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, (int) $user['id']]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        $updated = $this->loadRenter($req);

        return Response::json(['ok' => true, 'profile' => self::safeProfile($updated, (string) $user['email'])]);
    }

    /** GET /api/customer/units — katalog ketersediaan tanpa membocorkan data penyewa lain. */
    public function catalogApi(Request $req): Response
    {
        $this->renterId($req);
        $now = $this->app->clock()->now();
        $s = (string) ($req->query['start'] ?? '');
        $e = (string) ($req->query['end'] ?? '');
        $start = $s !== '' ? Availability::fromLocal($s) : $now->setTime((int) $now->format('H'), 0)->modify('+1 hour');
        $end = $e !== '' ? Availability::fromLocal($e) : $start?->modify('+1 day');
        $err = [];
        if ($start === null) {
            $err['start'] = 'Tanggal mulai tidak valid.';
        }
        if ($end === null) {
            $err['end'] = 'Tanggal selesai tidak valid.';
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $err['end'] = 'Waktu selesai harus setelah waktu mulai.';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Rentang waktu tidak valid.');
        }

        return Response::json([
            'start' => $start->format('Y-m-d\TH:i:s\Z'),
            'end' => $end->format('Y-m-d\TH:i:s\Z'),
            'days' => Fees::days($start, $end),
            'units' => $this->publicCatalog($start, $end),
        ]);
    }

    /** GET /api/customer/rentals — hanya riwayat milik penyewa yang login. */
    public function rentals(Request $req): Response
    {
        $renterId = $this->renterId($req);

        return Response::json(['rentals' => $this->ownRentals($renterId)]);
    }

    /**
     * POST /api/customer/rental-requests — ajukan permintaan sewa.
     * Status awal `dipesan`, unit TIDAK diubah menjadi `disewa` sebelum admin menyetujui/mengaktifkan.
     */
    public function createRentalRequest(Request $req): Response
    {
        $renter = $this->loadRenter($req);
        $renterId = (int) $renter['id'];
        $userId = (int) $req->attrs['user']['id'];

        if ((bool) $renter['blacklisted'] || $renter['verification'] !== 'lolos') {
            throw HttpException::forbidden('Akun Anda belum disetujui petugas untuk mengajukan penyewaan.');
        }

        $now = $this->app->clock()->now();
        $db = $this->app->db();
        $repo = new RentalRepo($db);
        $err = [];

        $start = Availability::fromLocal($req->str('start'));
        $end = Availability::fromLocal($req->str('end'));
        if ($start === null) {
            $err['start'] = 'Isi waktu mulai sewa.';
        } elseif ($start < $now->modify('-15 minutes')) {
            $err['start'] = 'Waktu mulai sudah lewat.';
        }
        if ($end === null) {
            $err['end'] = 'Isi waktu selesai sewa.';
        } elseif ($start !== null && $end <= $start) {
            $err['end'] = 'Waktu selesai harus setelah waktu mulai.';
        } elseif ($start !== null && Fees::days($start, $end) > self::MAX_DAYS) {
            $err['end'] = 'Maksimal ' . self::MAX_DAYS . ' hari per pengajuan.';
        }

        $unitId = (int) $req->input('unit_id', 0);
        $st = $db->prepare('SELECT id, code, plate, model, daily_rate, status FROM units WHERE id = ?');
        $st->execute([$unitId]);
        $unit = $st->fetch() ?: null;
        if ($unit === null || $unit['status'] === 'nonaktif') {
            $err['unit_id'] = 'Unit motor tidak tersedia.';
        } elseif ($unit['status'] === 'perawatan') {
            $err['unit_id'] = 'Unit sedang dalam perawatan.';
        } elseif ($start !== null && $end !== null && $end > $start) {
            $conflicts = Availability::conflicts($repo->blocking($start, $end, (int) $unit['id']), $start, $end, $now);
            if ($conflicts !== []) {
                // Jangan bocorkan nama atau kode transaksi penyewa lain.
                $err['unit_id'] = 'Unit tidak tersedia pada rentang waktu tersebut. Pilih jadwal atau motor lain.';
            }
        }

        $note = mb_substr($req->str('note'), 0, 500);
        if ($err !== []) {
            throw HttpException::validation($err, 'Pengajuan sewa belum dapat dikirim. Periksa isian Anda.');
        }
        \assert($start !== null && $end !== null && $unit !== null);

        $base = Fees::base($start, $end, (int) $unit['daily_rate']);
        $code = $repo->nextCode($now);
        $db->prepare(
            "INSERT INTO rentals (code, unit_id, renter_id, zone_id, start_at, end_at, status, payment,
             daily_rate, base_fee, total, created_by, requested_by_customer, customer_note, created_at)
             VALUES (?, ?, ?, NULL, ?, ?, 'dipesan', 'belum', ?, ?, ?, ?, 1, ?, ?)",
        )->execute([
            $code,
            (int) $unit['id'],
            $renterId,
            $start->format('Y-m-d H:i:s.v'),
            $end->format('Y-m-d H:i:s.v'),
            (int) $unit['daily_rate'],
            $base,
            $base,
            $userId,
            $note !== '' ? $note : null,
            $now->format('Y-m-d H:i:s.v'),
        ]);
        $rentalId = (int) $db->lastInsertId();
        Log::info('customer_rental_request', ['user_id' => $userId, 'rental_id' => $rentalId, 'unit_id' => (int) $unit['id']]);

        return Response::json([
            'ok' => true,
            'id' => $rentalId,
            'code' => $code,
            'status' => 'dipesan',
            'estimated_base_fee' => $base,
        ], 201);
    }

    /** POST /api/customer/rentals/{id}/cancel — penyewa hanya bisa membatalkan pengajuan miliknya yang masih `dipesan`. */
    public function cancelRentalRequest(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $rentalId = (int) $req->param('id');

        $st = $this->app->db()->prepare('SELECT id, renter_id, status FROM rentals WHERE id = ? AND renter_id = ?');
        $st->execute([$rentalId, $renterId]);
        $r = $st->fetch();
        if (!is_array($r)) {
            throw HttpException::notFound('Pengajuan sewa tidak ditemukan.');
        }
        if ($r['status'] !== 'dipesan') {
            throw HttpException::conflict('Hanya pengajuan yang menunggu persetujuan yang dapat dibatalkan.');
        }
        $this->app->db()->prepare("UPDATE rentals SET status = 'batal', base_fee = 0, total = 0 WHERE id = ? AND renter_id = ?")
            ->execute([$rentalId, $renterId]);

        return Response::json(['ok' => true, 'id' => $rentalId]);
    }

    /** @return list<array<string, mixed>> */
    private function ownRentals(int $renterId): array
    {
        $st = $this->app->db()->prepare(
            'SELECT x.id, x.code, x.start_at, x.end_at, x.returned_at, x.status, x.payment,
                    x.daily_rate, x.base_fee, x.late_fee, x.total, x.customer_note, x.handover_location,
                    x.requested_by_customer, x.created_at,
                    u.code AS unit_code, u.plate, u.model
             FROM rentals x
             JOIN units u ON u.id = x.unit_id
             WHERE x.renter_id = ?
             ORDER BY x.created_at DESC
             LIMIT 100',
        );
        $st->execute([$renterId]);

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'code' => (string) $r['code'],
            'unit_code' => (string) $r['unit_code'],
            'plate' => (string) $r['plate'],
            'model' => (string) $r['model'],
            'start_at' => (string) $r['start_at'],
            'end_at' => (string) $r['end_at'],
            'returned_at' => $r['returned_at'],
            'status' => (string) $r['status'],
            'payment' => (string) $r['payment'],
            'daily_rate' => (int) $r['daily_rate'],
            'base_fee' => (int) $r['base_fee'],
            'late_fee' => (int) $r['late_fee'],
            'total' => (int) $r['total'],
            'customer_note' => $r['customer_note'],
            'handover_location' => $r['handover_location'],
            'created_at' => (string) $r['created_at'],
        ], $st->fetchAll());
    }

    /**
     * Katalog publik motor untuk penyewa: tanpa konflik/nama/kode penyewa lain.
     *
     * @return list<array{id: int, code: string, model: string, daily_rate: int, status: string, available: bool, reason: ?string}>
     */
    private function publicCatalog(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $items = (new RentalRepo($this->app->db()))->availability($start, $end, $this->app->clock()->now());

        return array_map(static fn(array $u): array => [
            'id' => $u['id'],
            'code' => $u['code'],
            'model' => $u['model'],
            'daily_rate' => $u['daily_rate'],
            'status' => $u['status'],
            'available' => $u['available'],
            'reason' => $u['reason'],
        ], $items);
    }
}
