<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Auth\Auth;
use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\RenterRepo;
use MotoGuard\Support\Log;

/** Pendaftaran akun portal penyewa (atomic user + renter dalam satu transaksi). */
final class CustomerAuthController
{
    public const MIN_PASSWORD_LEN = 10;
    public const REG_RATE_MAX = 10;
    public const REG_RATE_WINDOW = 900;

    public function __construct(private App $app) {}

    public function registerForm(Request $req): Response
    {
        $user = $this->app->auth()->user();
        if ($user !== null) {
            return Response::redirect(AuthController::homeFor($user));
        }

        return $this->renderForm();
    }

    /** POST /register atau POST /api/customer/register */
    public function register(Request $req): Response
    {
        if ($this->app->auth()->user() !== null) {
            throw HttpException::forbidden('Anda sudah masuk. Keluar terlebih dahulu untuk membuat akun baru.');
        }

        $this->checkRateLimit($req->ip);

        $email = strtolower(trim($req->str('email')));
        $password = (string) ($req->body['password'] ?? '');
        $passwordConfirm = array_key_exists('password_confirmation', $req->body)
            ? (string) $req->body['password_confirmation']
            : null;
        $name = (string) preg_replace('/\s+/', ' ', $req->str('name'));
        $nikRaw = $req->str('nik');
        $birthDate = $req->str('birth_date');
        $gender = $req->str('gender');
        $phoneRaw = $req->str('phone');
        $simValid = $req->str('sim_valid_until');
        $addrStreet = mb_substr($req->str('address_street'), 0, 200);
        $addrCity = mb_substr($req->str('address_city'), 0, 100);
        $addrProvince = mb_substr($req->str('address_province'), 0, 100);
        $homeLat = $req->input('home_lat');
        $homeLng = $req->input('home_lng');
        $homeSource = $req->str('home_source', 'map_pin');
        $homeAccRaw = $req->input('home_accuracy_m');
        $consentPrivacy = filter_var($req->input('consent_privacy', $req->wantsJson() ? true : false), FILTER_VALIDATE_BOOL);

        $err = [];
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
            $err['email'] = 'Masukkan alamat email yang valid.';
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LEN) {
            $err['password'] = 'Kata sandi minimal ' . self::MIN_PASSWORD_LEN . ' karakter.';
        }
        if (!$req->wantsJson() || $passwordConfirm !== null) {
            if ($passwordConfirm === null || !hash_equals($password, $passwordConfirm)) {
                $err['password_confirmation'] = 'Konfirmasi kata sandi tidak cocok.';
            }
        }
        if (!$consentPrivacy) {
            $err['consent_privacy'] = 'Anda wajib menyetujui pemberitahuan privasi dan pemrosesan data pendaftaran.';
        }
        if (!$req->wantsJson() && mb_strlen($addrStreet) < 5) {
            $err['address_street'] = 'Isi alamat domisili saat ini (minimal 5 karakter).';
        }
        if (!$req->wantsJson() && mb_strlen($addrCity) < 2) {
            $err['address_city'] = 'Isi kota / kabupaten domisili.';
        }
        $homeCoords = null;
        if (($homeLat !== null && $homeLat !== '') || ($homeLng !== null && $homeLng !== '')) {
            $homeCoords = \MotoGuard\Repo\LocationRepo::validateCoords($homeLat, $homeLng);
            if ($homeCoords === null) {
                $err['home_lat'] = 'Koordinat titik rumah tidak valid.';
            }
            if (!in_array($homeSource, ['map_pin', 'browser_gps_at_home'], true)) {
                $homeSource = 'map_pin';
            }
        }
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $err['name'] = 'Isi nama lengkap sesuai KTP (3–120 huruf).';
        }
        $phone = Phone::normalize($phoneRaw);
        if (preg_match('/^628\d{7,11}$/', $phone) !== 1) {
            $err['phone'] = 'No HP diawali 08, 10–13 digit, mis. 0812 2134 0001.';
        }
        if (!in_array($gender, ['L', 'P'], true)) {
            $err['gender'] = 'Pilih jenis kelamin.';
        }
        if ($simValid !== '') {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $simValid);
            if ($d === false) {
                $err['sim_valid_until'] = 'Tanggal berlaku SIM tidak valid.';
            } elseif ($d < $this->app->clock()->now()->setTime(0, 0)) {
                $err['sim_valid_until'] = 'Masa berlaku SIM C sudah habis.';
            }
        }

        $nik = Nik::normalize($nikRaw);
        $nikCheck = Nik::check($nik, $birthDate, in_array($gender, ['L', 'P'], true) ? $gender : null, $this->app->clock()->now());
        if (!$nikCheck['valid']) {
            foreach ($nikCheck['checks'] as $c) {
                if ($c['ok']) {
                    continue;
                }
                $field = match ($c['key']) {
                    'cocok_lahir' => 'birth_date',
                    'gender' => 'gender',
                    default => 'nik',
                };
                $err[$field] ??= $c['message'];
            }
        }

        $db = $this->app->db();
        if (!isset($err['email'])) {
            $st = $db->prepare('SELECT id FROM users WHERE email = ?');
            $st->execute([$email]);
            if ($st->fetchColumn() !== false) {
                $err['email'] = 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.';
            }
        }

        if ($err !== []) {
            $this->recordRateHit($req->ip);
            if ($req->wantsJson()) {
                throw HttpException::validation($err, 'Pendaftaran belum dapat disimpan. Periksa isian Anda.');
            }

            return $this->renderForm($err, [
                'email' => $email,
                'name' => $name,
                'birth_date' => $birthDate,
                'gender' => $gender,
                'phone' => $phoneRaw,
                'sim_valid_until' => $simValid,
                'address_street' => $addrStreet,
                'address_city' => $addrCity,
                'address_province' => $addrProvince,
            ], 422);
        }

        $key = $this->app->appKey();
        $nikHmac = Nik::hmac($nik, $key);
        $phoneHmac = Phone::hmac($phone, $key);
        $repo = new RenterRepo($db);
        $matches = $repo->matches($nikHmac, $phoneHmac);

        // Status awal selalu membutuhkan pemeriksaan manual admin (tidak pernah otomatis 'lolos').
        $verification = 'menunggu_verifikasi';
        $internalNote = 'Pendaftaran mandiri melalui portal penyewa. Menunggu pemeriksaan dokumen & identitas oleh petugas.';
        $customerNote = 'Pendaftaran Anda telah diterima dan sedang menunggu pemeriksaan petugas.';
        foreach ($matches as $m) {
            if ($m['blacklisted']) {
                $verification = 'ditolak';
                $internalNote = 'R3 internal: cocok dengan data blacklist ' . $m['code'] . '.';
                $customerNote = 'Pendaftaran tidak dapat disetujui saat ini. Silakan hubungi admin rental.';
                break;
            }
            $verification = 'perlu_cek_manual';
            $internalNote = 'R2 internal: duplikasi identitas terdeteksi dengan ' . $m['code'] . '.';
            $customerNote = 'Pendaftaran Anda sedang dalam peninjauan tambahan oleh petugas.';
        }

        $nowStr = $this->app->clock()->now()->format('Y-m-d H:i:s.v');
        $hash = Auth::hash($password);

        $db->beginTransaction();
        try {
            $code = $repo->nextCode();
            $db->prepare(
                'INSERT INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date,
                 sim_valid_until, verification, verification_note, customer_note, created_at)
                 VALUES (?, NULL, ?, ?, ?, ?, NULL, NULL, ?, ?, ?, ?, ?)',
            )->execute([
                $code,
                $nikHmac,
                Nik::mask($nik),
                $phoneHmac,
                Phone::mask($phone),
                $simValid !== '' ? $simValid : null,
                $verification,
                $internalNote,
                $customerNote,
                $nowStr,
            ]);
            $renterId = (int) $db->lastInsertId();

            (new \MotoGuard\Repo\RenterPrivateDataRepo($db, $this->app->clock(), $key))->upsert($renterId, [
                'full_name' => $name,
                'birth_date' => $birthDate,
                'gender' => $gender,
                'phone_number' => $phone,
            ]);

            $db->prepare(
                "INSERT INTO users (email, name, password_hash, role, renter_id, created_at)
                 VALUES (?, ?, ?, 'penyewa', ?, ?)",
            )->execute([$email, $name, $hash, $renterId, $nowStr]);
            $userId = (int) $db->lastInsertId();

            $consentRepo = new \MotoGuard\Repo\ConsentRepo($db, $this->app->clock());
            $consentRepo->record($renterId, 'identity_documents');

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        // Simpan alamat/titik rumah terenkripsi secara terpisah bila penyewa menyertakan alamat atau koordinat saat mendaftar.
        if ($addrStreet !== '' || $homeCoords !== null) {
            $locRepo = new \MotoGuard\Repo\LocationRepo($db, $this->app->clock());
            $acc = is_numeric($homeAccRaw) && (float) $homeAccRaw > 0 && (float) $homeAccRaw <= \MotoGuard\Repo\LocationRepo::MAX_ACCURACY_M
                ? (float) $homeAccRaw
                : null;
            $locRepo->save(
                $renterId,
                'home',
                $homeCoords !== null ? $homeSource : 'map_pin',
                [
                    'lat' => $homeCoords !== null ? $homeCoords[0] : null,
                    'lng' => $homeCoords !== null ? $homeCoords[1] : null,
                    'address' => [
                        'street' => $addrStreet,
                        'city' => $addrCity,
                        'province' => $addrProvince,
                    ],
                ],
                $acc,
                $this->app->clock()->now(),
            );
            (new \MotoGuard\Repo\ConsentRepo($db, $this->app->clock()))->record($renterId, 'home_location');
        }

        $this->app->audit()->record($userId, 'customer_registered', 'renter', $renterId, 'success', "status={$verification}");

        $this->app->auth()->loginUser($userId);
        Log::info('customer_registered', ['user_id' => $userId, 'renter_code' => $code, 'status' => $verification]);

        if ($req->wantsJson()) {
            return Response::json([
                'ok' => true,
                'user' => ['id' => $userId, 'role' => 'penyewa'],
                'renter' => [
                    'code' => $code,
                    'verification' => self::publicStatus($verification),
                    'message' => $customerNote,
                ],
                'csrf' => $this->app->csrf()->token(),
            ], 201);
        }

        return Response::redirect('/customer');
    }

    /** Mapping status verifikasi agar detail anti-fraud internal tidak bocor ke penyewa. */
    public static function publicStatus(string $verification): string
    {
        return match ($verification) {
            'lolos' => 'disetujui',
            'perlu_perbaikan' => 'perlu_perbaikan',
            'ditolak' => 'ditolak',
            default => 'menunggu_pemeriksaan',
        };
    }

    private function checkRateLimit(string $ip): void
    {
        $since = $this->app->clock()->now()->modify('-' . self::REG_RATE_WINDOW . ' seconds')->format('Y-m-d H:i:s.v');
        $st = $this->app->db()->prepare(
            "SELECT COUNT(*) n, MIN(at) first_at FROM login_attempts WHERE at > ? AND ip = ? AND email = '__register__'",
        );
        $st->execute([$since, $ip]);
        $row = $st->fetch();
        if (is_array($row) && (int) $row['n'] >= self::REG_RATE_MAX) {
            $unlock = (new \DateTimeImmutable((string) $row['first_at'], new \DateTimeZone('UTC')))
                ->getTimestamp() + self::REG_RATE_WINDOW;
            $retry = max(1, $unlock - $this->app->clock()->now()->getTimestamp());
            throw HttpException::tooManyRequests($retry, 'Terlalu banyak percobaan pendaftaran. Coba lagi beberapa menit lagi.');
        }
    }

    private function recordRateHit(string $ip): void
    {
        $this->app->db()->prepare("INSERT INTO login_attempts (ip, email, at) VALUES (?, '__register__', ?)")
            ->execute([$ip, $this->app->clock()->now()->format('Y-m-d H:i:s.v')]);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function renderForm(array $errors = [], array $old = [], int $status = 200): Response
    {
        $branch = (new \MotoGuard\Repo\LocationRepo($this->app->db(), $this->app->clock()))->branch();

        return Response::html($this->app->view()->render('pages/register', [
            'title' => 'Daftar Penyewa',
            'csrf' => $this->app->csrf()->token(),
            'errors' => $errors,
            'old' => $old,
            'bare' => true,
            'styles' => ['/assets/vendor/leaflet/leaflet.css', '/assets/css/map.css'],
            'classicScripts' => ['/assets/vendor/leaflet/leaflet.js'],
            'scripts' => ['/assets/js/register-location.js'],
            'boot' => ['branch' => $branch, 'tileUrl' => \MotoGuard\Http\Kernel::tileUrl()],
        ]), $status);
    }
}
