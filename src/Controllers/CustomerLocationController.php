<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\ConsentRepo;
use MotoGuard\Repo\LocationRepo;

/**
 * Lokasi pendaftaran (one-shot) dan titik rumah/domisili milik penyewa yang sedang login.
 * Tidak menggunakan tracking berkelanjutan; koordinat & alamat dienkripsi sebelum disimpan.
 */
final class CustomerLocationController
{
    public const REG_SOURCES = ['browser_gps', 'map_pin'];
    public const HOME_SOURCES = ['browser_gps_at_home', 'map_pin'];

    public function __construct(private App $app) {}

    private function renterId(Request $req): int
    {
        $id = $req->attrs['renter_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            throw HttpException::forbidden('Profil penyewa tidak terhubung ke sesi Anda.');
        }

        return $id;
    }

    /** GET /api/customer/locations — hanya lokasi milik penyewa yang login. */
    public function show(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $locs = (new LocationRepo($this->app->db(), $this->app->clock()))->currentForRenter($renterId);

        return Response::json(['locations' => $locs])
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Pragma', 'no-cache');
    }

    /** POST /api/customer/locations/registration — satu kali saat pendaftaran, immutable setelah terkirim. */
    public function saveRegistration(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $userId = (int) $req->attrs['user']['id'];
        $repo = new LocationRepo($this->app->db(), $this->app->clock());

        if ($repo->hasLocation($renterId, 'registration')) {
            throw HttpException::conflict('Lokasi pendaftaran sudah tercatat dan tidak dapat diubah sendiri. Hubungi admin bila perlu koreksi.');
        }

        $err = [];
        $consent = filter_var($req->input('consent', false), FILTER_VALIDATE_BOOL);
        if (!$consent) {
            $err['consent'] = 'Anda harus menyetujui pencatatan lokasi pendaftaran terlebih dahulu.';
        }
        $source = $req->str('source');
        if (!in_array($source, self::REG_SOURCES, true)) {
            $err['source'] = 'Sumber lokasi harus browser_gps atau map_pin.';
        }
        $coords = LocationRepo::validateCoords($req->input('lat'), $req->input('lng'));
        if ($coords === null) {
            $err['lat'] = 'Koordinat lokasi tidak valid.';
        }
        [$accuracy, $accErr] = self::parseAccuracy($req->input('accuracy_m'));
        if ($accErr !== null) {
            $err['accuracy_m'] = $accErr;
        }
        $capturedAt = self::parseCapturedAt($req->str('captured_at'), $this->app->clock()->now());

        if ($err !== []) {
            throw HttpException::validation($err, 'Data lokasi pendaftaran belum valid.');
        }
        \assert($coords !== null);

        (new ConsentRepo($this->app->db(), $this->app->clock()))->record($renterId, 'registration_location');
        $locId = $repo->save(
            $renterId,
            'registration',
            $source,
            ['lat' => $coords[0], 'lng' => $coords[1], 'note' => mb_substr($req->str('note'), 0, 200)],
            $accuracy,
            $capturedAt,
        );
        $this->app->audit()->record($userId, 'location_registration_saved', 'renter_location', $locId, 'success', "source={$source}");

        return Response::json([
            'ok' => true,
            'id' => $locId,
            'location_type' => 'registration',
            'source' => $source,
            'verification_status' => 'unverified',
        ], 201)->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /** POST /api/customer/locations/home — titik rumah/domisili + alamat terstruktur (versi baru + audit). */
    public function saveHome(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $userId = (int) $req->attrs['user']['id'];
        $repo = new LocationRepo($this->app->db(), $this->app->clock());

        $err = [];
        if (!filter_var($req->input('consent', false), FILTER_VALIDATE_BOOL)) {
            $err['consent'] = 'Persetujuan pencatatan titik rumah wajib dicentang.';
        }
        if (!filter_var($req->input('home_declaration', false), FILTER_VALIDATE_BOOL)) {
            $err['home_declaration'] = 'Konfirmasi pernyataan alamat domisili saat ini wajib dicentang.';
        }
        $source = $req->str('source');
        if (!in_array($source, self::HOME_SOURCES, true)) {
            $err['source'] = 'Sumber titik rumah harus map_pin atau browser_gps_at_home.';
        }
        $coords = LocationRepo::validateCoords($req->input('lat'), $req->input('lng'));
        if ($coords === null) {
            $err['lat'] = 'Pilih titik rumah yang valid pada peta.';
        }
        [$accuracy, $accErr] = self::parseAccuracy($req->input('accuracy_m'));
        if ($accErr !== null) {
            $err['accuracy_m'] = $accErr;
        }

        $street = mb_substr($req->str('street'), 0, 200);
        $city = mb_substr($req->str('city'), 0, 100);
        $province = mb_substr($req->str('province'), 0, 100);
        if (mb_strlen($street) < 5) {
            $err['street'] = 'Isi nama jalan / nomor rumah domisili saat ini (minimal 5 karakter).';
        }
        if (mb_strlen($city) < 2) {
            $err['city'] = 'Isi kota / kabupaten domisili.';
        }

        if ($err !== []) {
            throw HttpException::validation($err, 'Data titik rumah belum lengkap atau tidak valid.');
        }
        \assert($coords !== null);

        $address = [
            'street' => $street,
            'rt_rw' => mb_substr($req->str('rt_rw'), 0, 30),
            'kelurahan' => mb_substr($req->str('kelurahan'), 0, 100),
            'kecamatan' => mb_substr($req->str('kecamatan'), 0, 100),
            'city' => $city,
            'province' => $province,
            'postal_code' => mb_substr($req->str('postal_code'), 0, 15),
        ];
        $capturedAt = self::parseCapturedAt($req->str('captured_at'), $this->app->clock()->now());

        $isUpdate = $repo->hasLocation($renterId, 'home');
        (new ConsentRepo($this->app->db(), $this->app->clock()))->record($renterId, 'home_location');
        $locId = $repo->save(
            $renterId,
            'home',
            $source,
            [
                'lat' => $coords[0],
                'lng' => $coords[1],
                'address' => $address,
                'note' => mb_substr($req->str('note'), 0, 200),
            ],
            $accuracy,
            $capturedAt,
        );
        $this->app->audit()->record(
            $userId,
            $isUpdate ? 'location_home_updated' : 'location_home_saved',
            'renter_location',
            $locId,
            'success',
            "source={$source}",
        );

        return Response::json([
            'ok' => true,
            'id' => $locId,
            'location_type' => 'home',
            'source' => $source,
            'verification_status' => 'unverified',
        ], 201)->withHeader('Cache-Control', 'private, no-store')->withHeader('Pragma', 'no-cache');
    }

    /** @return array{0: ?float, 1: ?string} */
    private static function parseAccuracy(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return [null, null];
        }
        if (!is_numeric($raw)) {
            return [null, 'Nilai akurasi tidak valid.'];
        }
        $v = (float) $raw;
        if (!is_finite($v) || $v <= 0 || $v > LocationRepo::MAX_ACCURACY_M) {
            return [null, 'Nilai akurasi di luar batas wajar (harus > 0 dan ≤ 50.000 m).'];
        }

        return [$v, null];
    }

    private static function parseCapturedAt(string $raw, \DateTimeImmutable $fallback): \DateTimeImmutable
    {
        if ($raw === '') {
            return $fallback;
        }
        try {
            return (new \DateTimeImmutable($raw))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
