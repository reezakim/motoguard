<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Auth\Auth;
use MotoGuard\Domain\Hmac;
use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Domain\RenterCheck;
use MotoGuard\Http\Bulk;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Repo\RenterPrivateDataRepo;
use MotoGuard\Repo\RenterRepo;
use MotoGuard\Security\DocumentStorage;
use MotoGuard\Security\MfaService;

/** /penyewa — daftar, pendaftaran dengan verifikasi R1–R3, loloskan cek manual, blacklist. */
final class RenterController
{
    public const FILTERS = [
        'semua' => 'Semua status',
        'menunggu_verifikasi' => 'Menunggu verifikasi',
        'perlu_cek_manual' => 'Perlu cek manual',
        'perlu_perbaikan' => 'Perlu perbaikan',
        'lolos' => 'Disetujui (Lolos)',
        'ditolak' => 'Ditolak',
        'blacklist' => 'Blacklist',
    ];

    public function __construct(private App $app) {}

    private function repo(): RenterRepo
    {
        return new RenterRepo($this->app->db(), $this->app->privateData());
    }

    /** GET /api/admin/renters — daftar penyewa (data minimal/masked). */
    public function indexApi(Request $req): Response
    {
        $filter = (string) ($req->query['f'] ?? 'semua');
        $filter = isset(self::FILTERS[$filter]) ? $filter : 'semua';
        $q = trim((string) ($req->query['q'] ?? ''));

        return Response::json([
            'renters' => $this->repo()->all($filter, $q),
            'counts' => $this->repo()->counts(),
        ]);
    }

    /** GET /api/admin/renters/{id} — detail penyewa untuk admin/petugas. */
    public function showApi(Request $req): Response
    {
        $r = $this->detail($this->load($req));
        unset($r['nik_hmac'], $r['kk_hmac'], $r['phone_hmac']);

        return Response::json([
            'renter' => $r,
            'rentals' => $this->repo()->rentals((int) $r['id']),
            'risk_events' => $this->repo()->riskEvents((int) $r['id']),
        ]);
    }

    public function page(Request $req): Response
    {
        $rawFilter = (string) ($req->query['status'] ?? $req->query['f'] ?? 'semua');
        $filter = match ($rawFilter) {
            'menunggu' => 'menunggu_verifikasi',
            'cek' => 'perlu_cek_manual',
            default => isset(self::FILTERS[$rawFilter]) ? $rawFilter : 'semua',
        };
        $q = trim((string) ($req->query['q'] ?? ''));
        $pageNum = max(1, (int) ($req->query['page'] ?? 1));
        $id = (int) ($req->query['id'] ?? 0);
        $detail = $id > 0 ? $this->repo()->find($id) : null;
        $detail = $detail !== null ? $this->detail($detail) : null;
        $isNew = ($req->query['baru'] ?? '') === '1';
        $paged = $this->repo()->paginate($filter, $q, $pageNum, 15);

        $user = $this->app->auth()->user() ?? [];
        $canDocs = Auth::hasPermission($user, 'view_documents');
        $documents = $detail !== null && $canDocs
            ? (new DocumentRepo($this->app->db(), $this->app->clock(), new DocumentStorage()))->listMetadataForRenter($id)
            : [];

        return (new Page($this->app))->render($req, 'pages/penyewa', 'Penyewa', 'penyewa', [
            'renters' => $paged['items'],
            'totalItems' => $paged['total'],
            'page' => $paged['page'],
            'totalPages' => $paged['total_pages'],
            'counts' => $this->repo()->counts(),
            'filter' => $filter,
            'q' => $q,
            'isNew' => $isNew,
            'detail' => $detail,
            'documents' => $documents,
            'canDocs' => $canDocs,
            'isAdmin' => ($user['role'] ?? '') === 'admin',
            'deleted' => match ((string) ($req->query['dihapus'] ?? '')) {
                'dihapus' => 'Penyewa dan semua datanya sudah dihapus.',
                'dianonimkan' => 'Data pribadi dan lampiran penyewa sudah dihapus. Riwayat sewanya tetap ada dengan nama "Penyewa dihapus".',
                default => null,
            },
            'history' => $detail !== null ? $this->repo()->rentals($id) : [],
            'risk' => $detail !== null ? $this->repo()->riskEvents($id) : [],
            'scripts' => $isNew ? ['/assets/js/penyewa.js', '/assets/js/ktp-scan.js'] : ['/assets/js/penyewa.js'],
        ]);
    }

    /** Pratinjau verifikasi live saat form diisi (tidak menyimpan). */
    public function check(Request $req): Response
    {
        [$eval] = $this->evaluate($req);

        return Response::json($eval);
    }

    public function create(Request $req): Response
    {
        $err = [];
        $name = (string) preg_replace('/\s+/', ' ', $req->str('name'));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $err['name'] = 'Isi nama lengkap sesuai KTP (3–120 huruf).';
        }
        $phone = Phone::normalize($req->str('phone'));
        if (preg_match('/^628\d{7,11}$/', $phone) !== 1) {
            $err['phone'] = 'No HP diawali 08, 10–13 digit, mis. 0812 2134 0001.';
        }
        $sim = $req->str('sim_valid_until');
        if ($sim !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $sim);
            if ($d === false) {
                $err['sim_valid_until'] = 'Tanggal berlaku SIM tidak valid.';
            } elseif ($d < $this->app->clock()->now()->setTime(0, 0)) {
                $err['sim_valid_until'] = 'SIM sudah habis berlaku. Minta SIM yang masih aktif.';
            }
        }
        $kk = $this->readKk($req, $err);
        $ktp = $this->readKtpFields($req, $err);
        [$eval, $nikNorm] = $this->evaluate($req);
        $r1 = $eval['rules'][0];
        if (!$r1['ok']) {
            foreach ($r1['checks'] as $c) {
                if ($c['ok'] || isset($c['warn'])) {
                    continue;
                }
                $field = match ($c['key']) {
                    'selfie' => 'selfie',
                    'cocok_lahir' => 'birth_date',
                    'gender' => 'gender',
                    default => 'nik',
                };
                $err[$field] ??= $c['message'];
            }
        }
        $duplicate = $eval['duplicate'];
        if ($duplicate !== null) {
            $err['nik'] ??= self::duplicateMessage($duplicate);
        }
        if ($err !== []) {
            throw HttpException::validation($err, match (true) {
                !$r1['ok'] => 'Ditolak R1: identitas belum valid. Perbaiki isian yang ditandai.',
                $duplicate !== null => self::duplicateMessage($duplicate),
                default => 'Periksa kembali isian penyewa.',
            });
        }

        $key = $this->app->appKey();
        $code = $this->repo()->nextCode();
        $db = $this->app->db();
        $db->beginTransaction();
        try {
            $db->prepare(
                'INSERT INTO renters (code, name, nik_hmac, nik_masked, kk_hmac, phone_hmac, phone_masked, gender, birth_date,
                 sim_valid_until, verification, verification_note, created_at) VALUES (?, NULL, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?)',
            )->execute([
                $code, Nik::hmac($nikNorm, $key), Nik::mask($nikNorm), $kk !== '' ? Hmac::of('kk', $kk, $key) : null,
                Phone::hmac($phone, $key), Phone::mask($phone),
                $sim !== '' ? $sim : null, $eval['result'], RenterCheck::note($eval),
                $this->app->clock()->now()->format('Y-m-d H:i:s.v'),
            ]);
            $renterId = (int) $db->lastInsertId();
            $this->app->privateData()->upsert($renterId, [
                'full_name' => $name,
                'birth_date' => $req->str('birth_date'),
                'gender' => $req->str('gender'),
                'phone_number' => $phone,
                'nik' => $nikNorm,
            ] + ($kk !== '' ? ['kk' => $kk] : []) + $ktp);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return Response::json(['ok' => true, 'id' => $renterId, 'code' => $code, 'result' => $eval['result']], 201);
    }

    /**
     * POST /api/admin/renters/{id}/identity — lengkapi NIK/KK/alamat KTP (mis. penyewa lama).
     * NIK/KK kosong berarti tidak diubah; isian alamat yang dikirim menimpa yang lama.
     */
    public function identity(Request $req): Response
    {
        $r = $this->load($req);
        $id = (int) $r['id'];
        $err = [];
        $kk = $this->readKk($req, $err);
        $changes = $this->readKtpFields($req, $err, true);
        $key = $this->app->appKey();
        $nik = '';
        $check = ['valid' => true, 'checks' => []];
        if ($req->str('nik') !== '') {
            $nik = Nik::normalize($req->str('nik'));
            $check = Nik::check($nik, (string) $r['birth_date'], (string) $r['gender'], $this->app->clock()->now());
            $duplicate = self::sameNik($this->repo()->matches(Nik::hmac($nik, $key), '-', $id));
            if (!$check['valid']) {
                $err['nik'] = implode(' ', array_column(array_filter($check['checks'], static fn(array $c): bool => !$c['ok'] && !isset($c['warn'])), 'message'));
            } elseif ($duplicate !== null) {
                $err['nik'] = self::duplicateMessage($duplicate);
            }
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Identitas belum bisa disimpan.');
        }
        $changes += ($nik !== '' ? ['nik' => $nik] : []) + ($kk !== '' ? ['kk' => $kk] : []);
        if ($changes === []) {
            throw HttpException::validation(['nik' => 'Isi minimal satu data yang ingin diubah.']);
        }

        $private = $this->app->privateData();
        $payload = $private->find($id) ?? [
            'full_name' => (string) $r['name'], 'birth_date' => (string) $r['birth_date'], 'gender' => (string) $r['gender'],
        ];
        $db = $this->app->db();
        $db->beginTransaction();
        try {
            if ($nik !== '') {
                $db->prepare('UPDATE renters SET nik_hmac = ?, nik_masked = ? WHERE id = ?')
                    ->execute([Nik::hmac($nik, $key), Nik::mask($nik), $id]);
                // NIK beda tanggal lahir/jenis kelamin dengan data tersimpan: tetap disimpan, tapi dicek manual dulu.
                $warns = array_column(array_filter($check['checks'], static fn(array $c): bool => isset($c['warn'])), 'message');
                if ($warns !== [] && $r['verification'] !== 'ditolak') {
                    $db->prepare("UPDATE renters SET verification = 'perlu_cek_manual', verification_note = ? WHERE id = ?")
                        ->execute([mb_substr(implode(' ', $warns) . ' (R1)', 0, 500), $id]);
                }
            }
            if ($kk !== '') {
                $db->prepare('UPDATE renters SET kk_hmac = ? WHERE id = ?')->execute([Hmac::of('kk', $kk, $key), $id]);
            }
            $private->upsert($id, array_merge($payload, $changes));
            $this->app->audit()->record((int) $req->attrs['user']['id'], 'renter_identity_updated', 'renter', $id, 'success', 'fields=' . implode(',', array_keys($changes)));
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return Response::json(['ok' => true, 'id' => $id]);
    }

    /**
     * POST /api/admin/renters/{id}/reveal — NIK/KK utuh. Admin langsung; petugas wajib MFA terkini.
     * Setiap pembukaan (dan penolakan) masuk audit log, tanpa nomornya.
     */
    public function reveal(Request $req): Response
    {
        $r = $this->load($req);
        $id = (int) $r['id'];
        $user = $req->attrs['user'];
        if ($user['role'] !== 'admin' && !$this->app->auth()->hasRecentMfa()) {
            $this->app->audit()->record((int) $user['id'], 'renter_identity_reveal_denied', 'renter', $id, 'denied', 'mfa');
            if (!(new MfaService($this->app->db(), $this->app->clock()))->isEnabled((int) $user['id'])) {
                throw HttpException::forbidden('Akun ini belum memakai MFA. Minta admin yang membuka datanya.');
            }
            throw new HttpException(403, 'MFA_REQUIRED', 'Butuh verifikasi MFA dalam 10 menit terakhir.');
        }
        $priv = $this->app->privateData()->find($id) ?? [];
        $out = ['nik' => $priv['nik'] ?? null, 'kk' => $priv['kk'] ?? null];
        $fields = array_keys(array_filter($out));
        $this->app->audit()->record((int) $user['id'], 'renter_identity_revealed', 'renter', $id, 'success', 'fields=' . implode(',', $fields));

        return Response::json($out + ['hide_after_sec' => 60])
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Pragma', 'no-cache');
    }

    /** Petugas meloloskan penyewa `perlu_cek_manual` / `menunggu_verifikasi` setelah cek manual. */
    public function approve(Request $req): Response
    {
        $r = $this->load($req);
        if (!in_array($r['verification'], [RenterCheck::CEK_MANUAL, 'menunggu_verifikasi', 'perlu_perbaikan', 'belum'], true)) {
            throw HttpException::conflict('Hanya penyewa berstatus menunggu atau perlu cek manual yang bisa diloloskan.');
        }
        if ((bool) $r['blacklisted']) {
            throw HttpException::conflict('Penyewa ada di blacklist. Cabut blacklist dulu.');
        }
        $reason = mb_substr($req->str('reason'), 0, 200);
        if (mb_strlen($reason) < 5) {
            throw HttpException::validation(['reason' => 'Tulis alasan singkat, mis. "Dokumen dan identitas sudah diperiksa."']);
        }
        $user = $this->app->auth()->user();
        $now = $this->app->clock()->now();
        $note = sprintf('Diloloskan %s oleh %s: %s', wib($now, 'd/m/Y H:i'), $user['name'] ?? '?', $reason);
        $this->app->db()->prepare(
            "UPDATE renters SET verification = 'lolos', verification_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?",
        )->execute([
            $note,
            $user['id'] ?? null,
            $now->format('Y-m-d H:i:s.v'),
            $r['id'],
        ]);

        return Response::json(['ok' => true, 'id' => (int) $r['id'], 'verification' => 'lolos']);
    }

    /** POST /api/admin/renters/{id}/verify — keputusan verifikasi manual (lolos / perlu_perbaikan / ditolak). */
    public function verify(Request $req): Response
    {
        $r = $this->load($req);
        $decision = $req->str('decision');
        if (!in_array($decision, ['lolos', 'perlu_perbaikan', 'ditolak'], true)) {
            throw HttpException::validation(['decision' => 'Pilih keputusan: lolos, perlu_perbaikan, atau ditolak.']);
        }
        if ($decision === 'lolos' && (bool) $r['blacklisted']) {
            throw HttpException::conflict('Penyewa ada di blacklist. Cabut blacklist dulu.');
        }
        $reason = mb_substr($req->str('reason'), 0, 300);
        if (mb_strlen($reason) < 5) {
            throw HttpException::validation(['reason' => 'Tulis alasan keputusan minimal 5 karakter.']);
        }
        $user = $this->app->auth()->user();
        $now = $this->app->clock()->now();
        $note = sprintf('[%s] %s oleh %s: %s', $decision, wib($now, 'd/m/Y H:i'), $user['name'] ?? '?', $reason);
        $this->app->db()->prepare(
            'UPDATE renters SET verification = ?, verification_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?',
        )->execute([
            $decision,
            $note,
            $user['id'] ?? null,
            $now->format('Y-m-d H:i:s.v'),
            $r['id'],
        ]);

        return Response::json(['ok' => true, 'id' => (int) $r['id'], 'verification' => $decision]);
    }

    /** R3: masukkan/cabut blacklist. */
    public function blacklist(Request $req): Response
    {
        $r = $this->load($req);
        $on = filter_var($req->input('on', true), FILTER_VALIDATE_BOOL);
        $reason = mb_substr($req->str('reason'), 0, 300);
        if ($on && mb_strlen($reason) < 5) {
            throw HttpException::validation(['reason' => 'Tulis alasan blacklist, mis. "Motor dibawa keluar kota tanpa izin."']);
        }
        $actorId = is_int($this->app->auth()->user()['id'] ?? null) ? $this->app->auth()->user()['id'] : null;
        if ($on) {
            $this->app->db()->prepare('UPDATE renters SET blacklisted = 1, verification_note = ? WHERE id = ?')
                ->execute(['Blacklist: ' . $reason, $r['id']]);
            $this->app->audit()->record($actorId, 'renter_blacklisted', 'renter', $r['id'], 'success', $reason);
        } else {
            $this->app->db()->prepare('UPDATE renters SET blacklisted = 0 WHERE id = ?')->execute([$r['id']]);
            $this->app->audit()->record($actorId, 'renter_unblacklisted', 'renter', $r['id'], 'success', $reason !== '' ? $reason : 'pencabutan blacklist');
        }

        return Response::json(['ok' => true, 'id' => (int) $r['id'], 'blacklisted' => $on]);
    }

    /**
     * POST /api/renters/{id}/delete — admin saja, konfirmasi ulang kata sandi, ketik kode penyewa.
     * Ditolak bila masih ada sewa dipesan/aktif atau penyewa di blacklist.
     */
    public function delete(Request $req): Response
    {
        $r = $this->load($req);
        $code = (string) $r['code'];
        if (strtoupper(trim($req->str('confirm'))) !== $code) {
            throw HttpException::validation(['confirm' => "Ketik {$code} persis untuk menghapus."]);
        }

        return Response::json(['ok' => true, 'id' => (int) $r['id'], 'mode' => $this->deleteOne($r, (int) $req->attrs['user']['id'])]);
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

                return ['label' => (string) $r['code'], 'result' => $this->deleteOne($r, $actor)];
            },
            fn(int $id): string => (string) ($this->repo()->find($id)['code'] ?? "#{$id}"),
        );
    }

    /**
     * Aturan hapus penyewa, sama untuk satu dan massal.
     *
     * @param array<string, mixed> $r
     *
     * @return string dihapus | dianonimkan
     */
    private function deleteOne(array $r, int $actor): string
    {
        $id = (int) $r['id'];
        if ((bool) $r['blacklisted']) {
            throw HttpException::conflict('Penyewa di blacklist tidak dihapus agar NIK-nya tetap tertolak bila mendaftar lagi. Cabut blacklist dulu bila memang ingin menghapus.');
        }
        $repo = $this->repo();
        $open = $repo->openRentalCodes($id);
        if ($open !== []) {
            throw HttpException::conflict('Masih ada sewa berjalan atau dipesan (' . implode(', ', $open) . '). Selesaikan atau batalkan dulu.');
        }
        $docs = (new DocumentRepo($this->app->db(), $this->app->clock(), new DocumentStorage()))->purgeRenter($id);
        $mode = $repo->delete($id, $this->app->clock()->now());
        $this->app->audit()->record($actor, 'renter_deleted', 'renter', $id, 'success', sprintf('code=%s;mode=%s;documents=%d', $r['code'], $mode, $docs));

        return $mode;
    }

    /** @return array<string, mixed> */
    private function load(Request $req): array
    {
        return $this->repo()->find((int) $req->param('id')) ?? throw HttpException::notFound('Penyewa tidak ditemukan');
    }

    /**
     * Tambahkan isian KTP dan KK tersamar ke baris detail. NIK/KK utuh tidak ikut.
     *
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function detail(array $r): array
    {
        $priv = $this->app->privateData()->find((int) $r['id']) ?? [];
        foreach (array_keys(RenterPrivateDataRepo::KTP_FIELDS) as $field) {
            $r[$field] = (string) ($priv[$field] ?? '');
        }
        $r['kk_masked'] = isset($priv['kk']) ? Nik::mask((string) $priv['kk']) : null;

        return $r;
    }

    /** @param array<string, string> $err */
    private function readKk(Request $req, array &$err): string
    {
        if ($req->str('kk') === '') {
            return '';
        }
        $kk = Nik::normalize($req->str('kk'));
        if (strlen($kk) !== 16) {
            $err['kk'] = 'Nomor KK harus 16 digit, sekarang ' . strlen($kk) . '.';
        }

        return $kk;
    }

    /**
     * @param array<string, string> $err
     * @param bool $onlySent hanya kunci yang ada di request (ubah sebagian)
     *
     * @return array<string, string>
     */
    private function readKtpFields(Request $req, array &$err, bool $onlySent = false): array
    {
        $out = [];
        foreach (RenterPrivateDataRepo::KTP_FIELDS as $field => $max) {
            if ($onlySent && !array_key_exists($field, $req->body)) {
                continue;
            }
            $value = $req->str($field);
            if (mb_strlen($value) > $max) {
                $err[$field] = "Maksimal {$max} huruf.";
            }
            $out[$field] = $value;
        }

        return $out;
    }

    /**
     * @param list<array{id: int, code: string, name: string, blacklisted: bool, same_nik: bool, same_phone: bool}> $matches
     *
     * @return array{id: int, code: string, name: string, blacklisted: bool}|null
     */
    private static function sameNik(array $matches): ?array
    {
        foreach ($matches as $m) {
            if ($m['same_nik']) {
                return ['id' => $m['id'], 'code' => $m['code'], 'name' => $m['name'], 'blacklisted' => $m['blacklisted']];
            }
        }

        return null;
    }

    /** @param array{code: string, name: string, blacklisted: bool} $d */
    private static function duplicateMessage(array $d): string
    {
        $note = $d['blacklisted'] ? ', ada di blacklist' : '';

        return "NIK sudah terdaftar atas {$d['code']} ({$d['name']}{$note}). Buka data penyewa itu.";
    }

    /**
     * @return array{0: array{result: string, rules: list<array{rule: string, title: string, ok: bool, checks: list<array{key: string, ok: bool, message: string, warn?: bool}>}>, duplicate: array{id: int, code: string, name: string, blacklisted: bool}|null}, 1: string}
     */
    private function evaluate(Request $req): array
    {
        $nik = Nik::normalize($req->str('nik'));
        $gender = $req->str('gender');
        $check = Nik::check($nik, $req->str('birth_date'), $gender !== '' ? $gender : null, $this->app->clock()->now());
        $phone = Phone::normalize($req->str('phone'));
        $key = $this->app->appKey();
        $matches = [];
        if (strlen($nik) === 16 || strlen($phone) >= 10) {
            $matches = $this->repo()->matches(
                strlen($nik) === 16 ? Nik::hmac($nik, $key) : '-',
                strlen($phone) >= 10 ? Phone::hmac($phone, $key) : '-',
            );
        }
        $selfie = filter_var($req->input('selfie', false), FILTER_VALIDATE_BOOL);

        return [RenterCheck::evaluate($check, $selfie, $matches) + ['duplicate' => self::sameNik($matches)], $nik];
    }
}
