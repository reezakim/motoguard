<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Domain\RenterCheck;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\RenterRepo;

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
        $r = $this->load($req);
        unset($r['nik_hmac'], $r['phone_hmac']);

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
        $paged = $this->repo()->paginate($filter, $q, $pageNum, 15);

        return (new Page($this->app))->render($req, 'pages/penyewa', 'Penyewa', 'penyewa', [
            'renters' => $paged['items'],
            'totalItems' => $paged['total'],
            'page' => $paged['page'],
            'totalPages' => $paged['total_pages'],
            'counts' => $this->repo()->counts(),
            'filter' => $filter,
            'q' => $q,
            'isNew' => ($req->query['baru'] ?? '') === '1',
            'detail' => $detail,
            'history' => $detail !== null ? $this->repo()->rentals($id) : [],
            'risk' => $detail !== null ? $this->repo()->riskEvents($id) : [],
            'scripts' => ['/assets/js/penyewa.js'],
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
        [$eval, $nikNorm] = $this->evaluate($req);
        $r1 = $eval['rules'][0];
        if (!$r1['ok']) {
            foreach ($r1['checks'] as $c) {
                if ($c['ok']) {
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
        if ($err !== []) {
            throw HttpException::validation($err, !$r1['ok'] ? 'Ditolak R1: identitas belum valid. Perbaiki isian yang ditandai.' : 'Periksa kembali isian penyewa.');
        }

        $key = $this->app->appKey();
        $code = $this->repo()->nextCode();
        $db = $this->app->db();
        $db->beginTransaction();
        try {
            $db->prepare(
                'INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date,
                 sim_valid_until, verification, verification_note, created_at) VALUES (?, NULL, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?)',
            )->execute([
                $code, Nik::hmac($nikNorm, $key), Nik::mask($nikNorm), Phone::hmac($phone, $key), Phone::mask($phone),
                $sim !== '' ? $sim : null, $eval['result'], RenterCheck::note($eval),
                $this->app->clock()->now()->format('Y-m-d H:i:s.v'),
            ]);
            $renterId = (int) $db->lastInsertId();
            $this->app->privateData()->upsert($renterId, [
                'full_name' => $name,
                'birth_date' => $req->str('birth_date'),
                'gender' => $req->str('gender'),
                'phone_number' => $phone,
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return Response::json(['ok' => true, 'id' => $renterId, 'code' => $code, 'result' => $eval['result']], 201);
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
            "UPDATE renters SET verification = 'lolos', verification_note = ?, customer_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?",
        )->execute([
            $note,
            'Identitas Anda telah diverifikasi dan disetujui petugas.',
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
        $customerMsg = mb_substr($req->str('customer_note'), 0, 300);
        if ($customerMsg === '') {
            $customerMsg = match ($decision) {
                'lolos' => 'Identitas Anda telah diverifikasi dan disetujui petugas.',
                'perlu_perbaikan' => 'Mohon perbarui data atau dokumen identitas Anda lalu kirim ulang untuk pemeriksaan.',
                'ditolak' => 'Pendaftaran belum dapat disetujui. Hubungi admin rental untuk informasi lebih lanjut.',
            };
        }
        $user = $this->app->auth()->user();
        $now = $this->app->clock()->now();
        $note = sprintf('[%s] %s oleh %s: %s', $decision, wib($now, 'd/m/Y H:i'), $user['name'] ?? '?', $reason);
        $this->app->db()->prepare(
            'UPDATE renters SET verification = ?, verification_note = ?, customer_note = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?',
        )->execute([
            $decision,
            $note,
            $customerMsg,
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

    /** @return array<string, mixed> */
    private function load(Request $req): array
    {
        return $this->repo()->find((int) $req->param('id')) ?? throw HttpException::notFound('Penyewa tidak ditemukan');
    }

    /**
     * @return array{0: array{result: string, rules: list<array{rule: string, title: string, ok: bool, checks: list<array{key: string, ok: bool, message: string}>}>}, 1: string}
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

        return [RenterCheck::evaluate($check, $selfie, $matches), $nik];
    }
}
