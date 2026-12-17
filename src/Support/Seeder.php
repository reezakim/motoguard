<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use MotoGuard\Auth\Auth;
use MotoGuard\Domain\Fees;
use MotoGuard\Domain\Nik;
use MotoGuard\Domain\Phone;
use MotoGuard\Rules\RiskScore;
use PDO;

/** Data demo sintetis & idempoten (kunci: kode unik). Semua nama/NIK/plat fiktif. */
final class Seeder
{
    public const ADMIN_EMAIL = 'admin@motoguard.test';
    public const GARAGE = [-6.8915, 107.6170];
    public const FALLBACK_ZONE = [[107.548, -6.885], [107.575, -6.845], [107.620, -6.840], [107.665, -6.858],
        [107.710, -6.880], [107.738, -6.915], [107.735, -6.945], [107.690, -6.968], [107.630, -6.972],
        [107.585, -6.960], [107.555, -6.935]];

    /** [kode, plat, model, tarif harian] */
    private const UNITS = [
        ['MTR-001', 'D 4521 ABC', 'Honda Vario 160', 100000],
        ['MTR-002', 'D 3187 UFK', 'Honda BeAT', 75000],
        ['MTR-003', 'D 6024 RHM', 'Honda Scoopy', 85000],
        ['MTR-004', 'D 2759 SAJ', 'Yamaha NMAX', 150000],
        ['MTR-005', 'D 5810 ZTL', 'Yamaha Aerox', 140000],
        ['MTR-006', 'D 1342 VBN', 'Honda PCX 160', 150000],
        ['MTR-007', 'D 7468 KGE', 'Honda Genio', 75000],
        ['MTR-008', 'D 2093 PWD', 'Yamaha Fazzio', 90000],
    ];

    /** [kode, nama, gender, tgl lahir, kecamatan, no HP, verifikasi, catatan, blacklist, skor] */
    private const RENTERS = [
        ['PNY-001', 'Dadang Suherman', 'L', '1990-03-14', '01', '081221340001', 'lolos', null, false, 0],
        ['PNY-002', 'Siti Rahayu Lestari', 'P', '1995-07-22', '05', '085722140002', 'lolos', null, false, 0],
        ['PNY-003', 'Asep Saepudin', 'L', '1988-11-02', '12', '081394560003', 'lolos', null, false, 10],
        ['PNY-004', 'Neng Wulan Sari', 'P', '2000-01-09', '08', '087825670004', 'lolos', null, false, 0],
        ['PNY-005', 'Ujang Kurniawan', 'L', '1992-05-30', '03', '082116780005', 'lolos', 'Dua kali telat > 1 hari dan keluar zona tanpa izin.', true, 85],
        ['PNY-006', 'Rina Marlina', 'P', '1997-09-17', '10', '081394560003', 'perlu_cek_manual', 'No HP sama dengan PNY-003 (R2).', false, 0],
    ];

    public function __construct(private PDO $db, private string $appKey, private Clock $clock) {}

    /** @return array<string, int> jumlah baris baru per tabel */
    public function run(string $adminPassword): array
    {
        $n = [];
        $this->db->beginTransaction();
        try {
            $n['users'] = $this->admin($adminPassword);
            $n['zones'] = $this->zone();
            $n['units'] = $this->units();
            $n['renters'] = $this->renters();
            $n['rentals'] = $this->rentals();
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $n;
    }

    private function admin(string $password): int
    {
        $st = $this->db->prepare('SELECT id FROM users WHERE email = ?');
        $st->execute([self::ADMIN_EMAIL]);
        if ($st->fetchColumn() !== false) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE email = ?')
                ->execute([Auth::hash($password), self::ADMIN_EMAIL]);

            return 0;
        }
        $this->db->prepare('INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, ?)')
            ->execute([self::ADMIN_EMAIL, 'Admin Rental', Auth::hash($password), 'admin']);

        return 1;
    }

    private function zone(): int
    {
        $file = dirname(__DIR__, 2) . '/data/geo/zone-bandung.geojson';
        $polygon = ['type' => 'Polygon', 'coordinates' => [[...self::FALLBACK_ZONE, self::FALLBACK_ZONE[0]]]];
        if (is_file($file)) {
            $geo = json_decode((string) file_get_contents($file), true);
            $g = $geo['features'][0]['geometry'] ?? $geo['geometry'] ?? $geo;
            if (is_array($g) && in_array($g['type'] ?? '', ['Polygon', 'MultiPolygon'], true)) {
                $polygon = $g;
            }
        }
        $id = $this->db->query('SELECT id FROM zones WHERE is_default = 1 LIMIT 1')->fetchColumn();
        $json = json_encode($polygon, JSON_THROW_ON_ERROR);
        if ($id !== false) {
            $this->db->prepare('UPDATE zones SET polygon = ? WHERE id = ?')->execute([$json, $id]);

            return 0;
        }
        $this->db->prepare("INSERT INTO zones (name, kind, polygon, is_default) VALUES ('Kota Bandung', 'izin', ?, 1)")
            ->execute([$json]);

        return 1;
    }

    private function units(): int
    {
        $new = 0;
        $insUnit = $this->db->prepare('INSERT IGNORE INTO units (code, plate, model, daily_rate) VALUES (?, ?, ?, ?)');
        $unitId = $this->db->prepare('SELECT id FROM units WHERE code = ?');
        $insDev = $this->db->prepare(
            "INSERT IGNORE INTO devices (id, unit_id, kind, label) VALUES (?, ?, 'tracker', ?)",
        );
        $insLive = $this->db->prepare(
            "INSERT IGNORE INTO unit_live (unit_id, lat, lng, live_state) VALUES (?, ?, ?, 'parkir')",
        );
        foreach (self::UNITS as $i => [$code, $plate, $model, $rate]) {
            $insUnit->execute([$code, $plate, $model, $rate]);
            $new += $insUnit->rowCount();
            $unitId->execute([$code]);
            $id = (int) $unitId->fetchColumn();
            $dev = sprintf('sim-%02d', $i + 1);
            $insDev->execute([$dev, $id, 'Simulator ' . $dev]);
            $insLive->execute([$id, self::GARAGE[0], self::GARAGE[1]]);
        }

        return $new;
    }

    /** NIK sintetis valid R1: 32 73 KK DDMMYY SSSS (Kota Bandung; perempuan DD+40). */
    public static function syntheticNik(string $kec, string $birthDate, string $gender, int $serial): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $birthDate));
        $dd = $gender === 'P' ? $d + 40 : $d;

        return sprintf('3273%s%02d%02d%02d%04d', $kec, $dd, $m, $y % 100, $serial);
    }

    private function renters(): int
    {
        $new = 0;
        $ins = $this->db->prepare(
            'INSERT IGNORE INTO renters (code, name, nik_hmac, nik_masked, phone_hmac, phone_masked, gender, birth_date,
             sim_valid_until, verification, verification_note, risk_score, blacklisted, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $created = $this->clock->now()->modify('-40 days')->format('Y-m-d H:i:s');
        foreach (self::RENTERS as $i => [$code, $name, $g, $birth, $kec, $phone, $verif, $note, $bl, $score]) {
            $nik = self::syntheticNik($kec, $birth, $g, $i + 1);
            $ins->execute([
                $code, $name, Nik::hmac($nik, $this->appKey), Nik::mask($nik),
                Phone::hmac($phone, $this->appKey), Phone::mask($phone), $g, $birth,
                $this->clock->now()->modify('+2 years')->format('Y-m-d'), $verif, $note, $score, (int) $bl, $created,
            ]);
            $new += $ins->rowCount();
            // Sinkronkan juga payload terenkripsi bila DATA_ENCRYPTION_KEY tersedia.
            if (Env::get('DATA_ENCRYPTION_KEY') !== null && Env::get('DATA_ENCRYPTION_KEY') !== '') {
                $rid = (int) $this->db->query('SELECT id FROM renters WHERE code = ' . $this->db->quote($code))->fetchColumn();
                if ($rid > 0) {
                    $private = new \MotoGuard\Repo\RenterPrivateDataRepo($this->db, $this->clock, $this->appKey);
                    $kk = sprintf('3273%s010120%04d', $kec, $i + 1);
                    // Isian yang sudah diubah admin menang atas nilai seed.
                    $private->upsert($rid, ($private->find($rid) ?? []) + [
                        'full_name' => $name,
                        'birth_date' => $birth,
                        'gender' => $g,
                        'phone_number' => $phone,
                        'nik' => $nik,
                        'kk' => $kk,
                    ]);
                    $this->db->prepare('UPDATE renters SET kk_hmac = COALESCE(kk_hmac, ?) WHERE id = ?')
                        ->execute([\MotoGuard\Domain\Hmac::of('kk', $kk, $this->appKey), $rid]);
                }
            }
        }

        return $new;
    }

    private static function hourFloor(\DateTimeImmutable $t): \DateTimeImmutable
    {
        return $t->setTime((int) $t->format('H'), 0);
    }

    private function rentals(): int
    {
        $ids = fn(string $table): array => $this->db->query("SELECT code, id FROM {$table}")->fetchAll(PDO::FETCH_KEY_PAIR);
        $units = $ids('units');
        $renters = $ids('renters');
        $zone = (int) $this->db->query('SELECT id FROM zones WHERE is_default = 1 LIMIT 1')->fetchColumn();
        $admin = $this->db->query("SELECT id FROM users WHERE email = '" . self::ADMIN_EMAIL . "'")->fetchColumn();
        $rates = array_column(self::UNITS, 3, 0);
        $now = $this->clock->now();
        $ins = $this->db->prepare(
            'INSERT IGNORE INTO rentals (code, unit_id, renter_id, zone_id, start_at, end_at, returned_at, status,
             payment, daily_rate, base_fee, zone_fee, late_fee, total, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        );
        $fmt = static fn(\DateTimeImmutable $t): string => $t->format('Y-m-d H:i:s');
        $risk = $this->db->prepare('INSERT INTO risk_events (renter_id, rental_id, kind, points, created_at) VALUES (?, ?, ?, ?, ?)');
        $seq = 0;
        $new = 0;

        // Riwayat selesai 30 hari terakhir (deterministik): [hari lalu mulai, unit, penyewa, lama hari, menit luar zona, jam telat]
        $history = [
            [29, 'MTR-001', 'PNY-001', 2, 0, 0], [28, 'MTR-004', 'PNY-005', 3, 95, 26], [27, 'MTR-002', 'PNY-002', 1, 0, 0],
            [25, 'MTR-006', 'PNY-003', 2, 45, 0], [24, 'MTR-003', 'PNY-004', 1, 0, 0], [22, 'MTR-005', 'PNY-001', 3, 0, 2],
            [21, 'MTR-007', 'PNY-002', 2, 0, 0], [19, 'MTR-008', 'PNY-005', 2, 0, 30], [18, 'MTR-001', 'PNY-003', 1, 0, 0],
            [16, 'MTR-002', 'PNY-004', 2, 20, 0], [15, 'MTR-004', 'PNY-001', 1, 0, 0], [13, 'MTR-006', 'PNY-002', 3, 0, 0],
            [12, 'MTR-003', 'PNY-003', 2, 0, 5], [10, 'MTR-005', 'PNY-004', 1, 0, 0], [9, 'MTR-007', 'PNY-001', 2, 60, 0],
            [8, 'MTR-008', 'PNY-002', 1, 0, 0], [6, 'MTR-001', 'PNY-004', 2, 0, 0], [5, 'MTR-006', 'PNY-003', 1, 0, 1],
            [4, 'MTR-002', 'PNY-001', 2, 0, 0], [3, 'MTR-007', 'PNY-002', 1, 15, 0],
        ];
        foreach ($history as [$ago, $u, $r, $days, $outMin, $lateH]) {
            $rate = $rates[$u];
            $start = $now->setTime(8 + $seq % 5, 0)->modify("-{$ago} days");
            $end = $start->modify("+{$days} days");
            $returned = $end->modify("+{$lateH} hours")->modify('-' . (($seq * 7) % 50) . ' minutes');
            $base = $days * $rate;
            $zoneFee = Fees::zone($outMin);
            $late = Fees::lateFor($lateH, $rate);
            $code = sprintf('TRX-2026-%04d', ++$seq);
            $ins->execute([$code, $units[$u], $renters[$r], $zone, $fmt($start), $fmt($end), $fmt($returned),
                'selesai', 'lunas', $rate, $base, $zoneFee, $late, $base + $zoneFee + $late, $admin, $fmt($start)]);
            $new += $ins->rowCount();
            // R6: poin risiko dari riwayat (sumber skor penyewa); idempoten per transaksi.
            $rentalId = (int) $this->db->query('SELECT id FROM rentals WHERE code = ' . $this->db->quote($code))->fetchColumn();
            $has = (int) $this->db->query("SELECT COUNT(*) FROM risk_events WHERE rental_id = {$rentalId}")->fetchColumn();
            $alerts = $r === 'PNY-005' && $ago === 28 ? ['signal_lost' => 1] : [];
            foreach ($has === 0 ? RiskScore::eventsForReturn($lateH, $outMin, $alerts, 'lunas') : [] as $ev) {
                $risk->execute([$renters[$r], $rentalId, $ev['kind'], $ev['points'], $fmt($returned)]);
            }
        }
        $this->db->exec('UPDATE renters r SET risk_score = (SELECT COALESCE(SUM(points), 0) FROM risk_events e WHERE e.renter_id = r.id)');

        // 5 sewa aktif. PNY-001 menyewa 2 unit (rombongan keluarga).
        $active = [
            ['MTR-001', 'PNY-001', -20, 28], ['MTR-002', 'PNY-002', -6, 18], ['MTR-003', 'PNY-003', -26, 1],
            ['MTR-004', 'PNY-004', -3, 45], ['MTR-005', 'PNY-001', -20, 28],
        ];
        $setUnit = $this->db->prepare("UPDATE units SET status = 'disewa' WHERE code = ?");
        foreach ($active as [$u, $r, $startH, $endH]) {
            $rate = $rates[$u];
            $start = self::hourFloor($now->modify("{$startH} hours"));
            $end = self::hourFloor($now->modify("+{$endH} hours"));
            $days = max(1, (int) ceil(($end->getTimestamp() - $start->getTimestamp()) / 86400));
            $code = sprintf('TRX-2026-%04d', ++$seq);
            $ins->execute([$code, $units[$u], $renters[$r], $zone, $fmt($start), $fmt($end), null, 'aktif',
                'sebagian', $rate, $days * $rate, 0, 0, $days * $rate, $admin, $fmt($start)]);
            if ($ins->rowCount() > 0) {
                ++$new;
                $setUnit->execute([$u]);
            }
        }

        return $new;
    }
}
