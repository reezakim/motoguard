<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Bulk;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\UnitRepo;
use MotoGuard\Support\Seeder;
use MotoGuard\Support\UnitPhoto;

/** /armada — CRUD unit + pasang perangkat. */
final class ArmadaController
{
    public const STATUSES = ['tersedia' => 'Tersedia', 'perawatan' => 'Perawatan', 'nonaktif' => 'Nonaktif'];

    public const FILTER_STATUSES = [
        'semua' => 'Semua status',
        'tersedia' => 'Tersedia',
        'disewa' => 'Disewa',
        'perawatan' => 'Perawatan',
        'nonaktif' => 'Nonaktif',
    ];

    public function __construct(private App $app) {}

    private function repo(): UnitRepo
    {
        return new UnitRepo($this->app->db());
    }

    public function page(Request $req): Response
    {
        $edit = isset($req->query['edit']) ? $this->repo()->find((int) $req->query['edit']) : null;
        $status = (string) ($req->query['status'] ?? 'semua');
        $status = isset(self::FILTER_STATUSES[$status]) ? $status : 'semua';
        $q = trim((string) ($req->query['q'] ?? ''));
        $pageNum = max(1, (int) ($req->query['page'] ?? 1));
        $paged = $this->repo()->paginate($status, $q, $pageNum, 15);

        return (new Page($this->app))->render($req, 'pages/armada', 'Armada', 'armada', [
            'units' => $paged['items'],
            'totalItems' => $paged['total'],
            'page' => $paged['page'],
            'totalPages' => $paged['total_pages'],
            'status' => $status,
            'q' => $q,
            'edit' => $edit,
            'isNew' => ($req->query['baru'] ?? '') === '1',
            'scripts' => ['/assets/js/armada.js'],
        ]);
    }

    public function index(Request $req): Response
    {
        return Response::json(['units' => $this->repo()->all()]);
    }

    public function create(Request $req): Response
    {
        $data = $this->validate($req, null);
        $db = $this->app->db();
        $db->beginTransaction();
        $db->prepare('INSERT INTO units (code, plate, model, daily_rate, status, notes) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$data['code'], $data['plate'], $data['model'], $data['daily_rate'], $data['status'], $data['notes']]);
        $id = (int) $db->lastInsertId();
        $db->prepare("INSERT INTO unit_live (unit_id, lat, lng, live_state) VALUES (?, ?, ?, 'parkir')")
            ->execute([$id, Seeder::GARAGE[0], Seeder::GARAGE[1]]);
        $this->repo()->pairDevice($id, $data['device_id'], $data['device_kind']);
        $db->commit();

        return Response::json(['ok' => true, 'id' => $id], 201);
    }

    public function update(Request $req): Response
    {
        $id = (int) $req->param('id');
        $unit = $this->repo()->find($id) ?? throw HttpException::notFound('Unit tidak ditemukan');
        $data = $this->validate($req, $unit);
        $db = $this->app->db();
        $db->beginTransaction();
        $db->prepare('UPDATE units SET code = ?, plate = ?, model = ?, daily_rate = ?, status = ?, notes = ? WHERE id = ?')
            ->execute([$data['code'], $data['plate'], $data['model'], $data['daily_rate'], $data['status'], $data['notes'], $id]);
        $this->repo()->pairDevice($id, $data['device_id'], $data['device_kind']);
        $db->commit();

        return Response::json(['ok' => true, 'id' => $id]);
    }

    /** POST /api/units/{id}/photo — multipart `photo`; mengganti foto lama. */
    public function photoUpload(Request $req): Response
    {
        $id = (int) $req->param('id');
        $unit = $this->repo()->find($id) ?? throw HttpException::notFound('Unit tidak ditemukan');
        $file = $req->files['photo'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw HttpException::validation(['photo' => 'Pilih foto JPG, PNG, atau WebP (maksimal 3 MB).']);
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $raw = $tmp !== '' && is_file($tmp) ? @file_get_contents($tmp) : ($file['content'] ?? false);
        if ($tmp !== '' && is_file($tmp)) {
            @unlink($tmp);
        }
        if (!is_string($raw)) {
            throw HttpException::validation(['photo' => 'Foto tidak dapat dibaca.']);
        }
        $photos = new UnitPhoto();
        $key = $photos->store($raw, (string) ($file['name'] ?? ''));
        $this->app->db()->prepare('UPDATE units SET photo_path = ? WHERE id = ?')->execute([$key, $id]);
        if (is_string($unit['photo_path'] ?? null)) {
            $photos->delete($unit['photo_path']);
        }

        return Response::json(['ok' => true, 'id' => $id, 'photo' => $key], 201);
    }

    /** POST /api/units/{id}/photo/delete */
    public function photoDelete(Request $req): Response
    {
        $id = (int) $req->param('id');
        $unit = $this->repo()->find($id) ?? throw HttpException::notFound('Unit tidak ditemukan');
        $this->app->db()->prepare('UPDATE units SET photo_path = NULL WHERE id = ?')->execute([$id]);
        if (is_string($unit['photo_path'] ?? null)) {
            (new UnitPhoto())->delete($unit['photo_path']);
        }

        return Response::json(['ok' => true, 'id' => $id]);
    }

    /** GET /api/units/{id}/photo?s=thumb|full&v=<kunci> — ber-auth; v di URL membuat cache aman diperpanjang. */
    public function photo(Request $req): Response
    {
        $unit = $this->repo()->find((int) $req->param('id'));
        $key = is_array($unit) && is_string($unit['photo_path'] ?? null) ? $unit['photo_path'] : null;
        $size = $req->str('s') === 'thumb' ? 'thumb' : 'full';
        $bytes = $key !== null ? (new UnitPhoto())->read($key, $size) : null;
        if ($key === null || $bytes === null) {
            throw HttpException::notFound('Foto tidak ada');
        }
        $etag = '"' . $key . '-' . $size . '"';
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($req->header('if-none-match') === $etag) {
            return new Response(304, '', $headers);
        }

        return new Response(200, $bytes, $headers + ['Content-Type' => 'image/webp', 'Content-Length' => (string) strlen($bytes)]);
    }

    /** Hapus unit tanpa riwayat; unit dengan riwayat sewa dinonaktifkan saja. */
    public function delete(Request $req): Response
    {
        $id = (int) $req->param('id');
        $unit = $this->repo()->find($id) ?? throw HttpException::notFound('Unit tidak ditemukan');

        return Response::json(['ok' => true, 'id' => $id, 'action' => $this->deleteOne($unit)]);
    }

    public function bulkDelete(Request $req): Response
    {
        $ids = Bulk::ids($req);
        Bulk::confirmDelete($req);
        $actor = (int) $req->attrs['user']['id'];

        return Bulk::run(
            $ids,
            function (int $id) use ($actor): array {
                $unit = $this->repo()->find($id) ?? throw HttpException::notFound('Sudah tidak ada.');
                $action = $this->deleteOne($unit);
                $this->app->audit()->record($actor, 'unit_deleted', 'unit', $id, 'success', sprintf('code=%s;action=%s', $unit['code'], $action));

                return ['label' => (string) $unit['plate'], 'result' => $action];
            },
            fn(int $id): string => (string) ($this->repo()->find($id)['plate'] ?? "#{$id}"),
        );
    }

    /**
     * Unit dengan riwayat sewa hanya dinonaktifkan agar riwayat tetap utuh; tanpa riwayat dihapus.
     *
     * @param array<string, mixed> $unit
     *
     * @return string nonaktif | hapus
     */
    private function deleteOne(array $unit): string
    {
        $id = (int) $unit['id'];
        if ($unit['status'] === 'disewa') {
            throw HttpException::conflict('Unit sedang disewa. Selesaikan sewa dulu.');
        }
        $st = $this->app->db()->prepare('SELECT COUNT(*) FROM rentals WHERE unit_id = ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() > 0) {
            $this->app->db()->prepare("UPDATE units SET status = 'nonaktif' WHERE id = ?")->execute([$id]);

            return 'nonaktif';
        }
        $this->app->db()->prepare('DELETE FROM units WHERE id = ?')->execute([$id]);
        if (is_string($unit['photo_path'] ?? null)) {
            (new UnitPhoto())->delete($unit['photo_path']);
        }

        return 'hapus';
    }

    /**
     * @param array<string, mixed>|null $unit
     *
     * @return array{code: string, plate: string, model: string, daily_rate: int, status: string, notes: ?string, device_id: string, device_kind: string}
     */
    private function validate(Request $req, ?array $unit): array
    {
        $id = $unit === null ? null : (int) $unit['id'];
        $err = [];
        $code = strtoupper($req->str('code'));
        $plate = strtoupper((string) preg_replace('/\s+/', ' ', $req->str('plate')));
        $model = $req->str('model');
        $rate = $req->str('daily_rate');
        $status = $req->str('status', 'tersedia');
        $device = $req->str('device_id');

        if (preg_match('/^[A-Z0-9-]{3,20}$/', $code) !== 1) {
            $err['code'] = 'Kode 3–20 karakter huruf/angka/strip, mis. MTR-009.';
        } elseif ($this->repo()->codeTaken($code, $id)) {
            $err['code'] = "Kode {$code} sudah dipakai unit lain.";
        }
        if (preg_match('/^[A-Z]{1,2} \d{1,4} [A-Z]{1,3}$/', $plate) !== 1) {
            $err['plate'] = 'Format plat: huruf wilayah, angka, huruf akhir, contoh D 4521 ABC.';
        } elseif ($this->repo()->plateTaken($plate, $id)) {
            $err['plate'] = "Plat {$plate} sudah terdaftar.";
        }
        if (mb_strlen($model) < 2 || mb_strlen($model) > 80) {
            $err['model'] = 'Isi model motor, mis. Honda Vario 160.';
        }
        if (!ctype_digit($rate) || (int) $rate < 10000 || (int) $rate > 5000000) {
            $err['daily_rate'] = 'Tarif harian dalam rupiah, antara 10.000 dan 5.000.000.';
        }
        if ($unit !== null && $unit['status'] === 'disewa') {
            $status = 'disewa'; // status sewa hanya berubah lewat transaksi
        } elseif (!isset(self::STATUSES[$status])) {
            $err['status'] = 'Pilih status yang tersedia.';
        }
        if ($device !== '') {
            if (preg_match('/^[\w.:-]{1,64}$/', $device) !== 1) {
                $err['device_id'] = 'ID perangkat huruf/angka, maks 64.';
            } else {
                $d = $this->repo()->device($device);
                if ($d !== null && $d['unit_id'] !== null && $d['unit_id'] !== $id) {
                    $err['device_id'] = "Perangkat {$device} sudah terpasang di unit lain. Lepas dulu dari unit itu.";
                }
            }
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Periksa kembali isian unit.');
        }

        return [
            'code' => $code, 'plate' => $plate, 'model' => $model, 'daily_rate' => (int) $rate, 'status' => $status,
            'notes' => $req->str('notes') !== '' ? mb_substr($req->str('notes'), 0, 500) : null,
            'device_id' => $device, 'device_kind' => 'tracker',
        ];
    }
}
