<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

use MotoGuard\Support\Clock;
use MotoGuard\Support\Log;
use PDO;
use Random\Randomizer;

/**
 * Orkestrator motor palsu. Membaca DB (sewa aktif, sim_control), mengirim posisi via HTTP ke INGEST_URL,
 * menjalankan perintah dari balasan JSON dan meng-ack-nya.
 */
final class Simulator
{
    public const HEARTBEAT_SEC = 30.0;
    public const SYNC_SEC = 5.0;
    public const LOOPS = ['kota-loop-1', 'kota-loop-2', 'kota-loop-3'];

    /** @var array<int, Bike> unit_id → motor */
    private array $bikes = [];

    /** @var array<int, float> unit_id → detik sejak paket terakhir */
    private array $sinceSent = [];

    /** @var array<int, int> unit_id → id sim_control yang sedang berjalan */
    private array $running = [];
    private float $sinceSync = 1e9;

    /** @var array<string, int> statistik per menit */
    public array $stats = ['sent' => 0, 'failed' => 0, 'commands' => 0, 'scenarios' => 0];

    /** @param array<string, Route> $routes */
    public function __construct(
        private PDO $db,
        private array $routes,
        private Transport $http,
        private Clock $clock,
        private Randomizer $rng,
        private string $ingestUrl,
        private float $interval = 2.0,
        private int $maxUnits = 8,
        private float $timeScale = 1.0,
    ) {}

    /** @return array<int, Bike> */
    public function bikes(): array
    {
        return $this->bikes;
    }

    /** Satu langkah simulasi sebesar $dt detik. */
    public function step(float $dt): void
    {
        $this->sinceSync += $dt;
        if ($this->sinceSync >= self::SYNC_SEC) {
            $this->sinceSync = 0.0;
            $this->syncUnits();
            $this->pollScenarios();
        }
        foreach ($this->bikes as $unitId => $bike) {
            for ($t = $dt; $t > 0; $t -= 0.5) {
                $bike->tick(min(0.5, $t));
            }
            $this->sinceSent[$unitId] = ($this->sinceSent[$unitId] ?? 1e9) + $dt;
            $due = $bike->isActive() ? $this->interval : self::HEARTBEAT_SEC;
            if ($this->sinceSent[$unitId] + 1e-6 >= $due) {
                $this->send($bike);
            }
            if ($bike->scenarioDone && isset($this->running[$unitId])) {
                $this->finishScenario($unitId);
            }
        }
    }

    private function send(Bike $bike): void
    {
        $packet = $bike->packet($this->clock->now());
        if ($packet === null) {
            return;
        }
        $this->sinceSent[$bike->unitId] = 0.0;
        $reply = $this->http->send($this->ingestUrl, $packet);
        if ($reply === null) {
            ++$this->stats['failed'];

            return;
        }
        ++$this->stats['sent'];
        foreach ($reply['commands'] ?? [] as $cmd) {
            if (!is_array($cmd) || !isset($cmd['id'], $cmd['type'])) {
                continue;
            }
            match ($cmd['type']) {
                'engine_cut' => $bike->cutEngine(),
                'engine_restore' => $bike->restoreEngine(),
                default => null,
            };
            ++$this->stats['commands'];
            $ack = preg_replace('#/ingest/osmand$#', '/ingest/commands/' . (int) $cmd['id'] . '/ack', $this->ingestUrl);
            $this->http->send((string) $ack, ['device' => $bike->deviceId, 'ok' => 'true'], 'POST');
        }
    }

    /** Buat/hapus motor sesuai device sim terdaftar; atur jalan/parkir sesuai sewa aktif. */
    public function syncUnits(): void
    {
        $rows = $this->db->query(
            "SELECT d.id AS device_id, u.id AS unit_id,
                    EXISTS(SELECT 1 FROM rentals r WHERE r.unit_id = u.id AND r.status = 'aktif') AS rented,
                    l.engine_cut, l.lat, l.lng
             FROM devices d JOIN units u ON u.id = d.unit_id
             LEFT JOIN unit_live l ON l.unit_id = u.id
             WHERE d.kind = 'sim' AND u.status <> 'nonaktif'
             ORDER BY u.id",
        )->fetchAll();
        $seen = [];
        foreach (array_slice($rows, 0, $this->maxUnits) as $i => $row) {
            $unitId = (int) $row['unit_id'];
            $seen[$unitId] = true;
            $rented = (bool) $row['rented'];
            $bike = $this->bikes[$unitId] ?? null;
            if ($bike === null) {
                $loop = $this->routes[self::LOOPS[$i % count(self::LOOPS)]] ?? null;
                $bike = new Bike($unitId, (string) $row['device_id'], $loop, $this->rng, $i, $this->timeScale);
                $this->bikes[$unitId] = $bike;
                $bike->rented = $rented;
                if ((bool) $row['engine_cut']) {
                    $bike->cutEngine();
                }
                if ($rented && $loop !== null) {
                    // Lanjut dari posisi terakhir yang diketahui (restart mulus); tanpa posisi → titik acak.
                    $at = $row['lat'] !== null
                        ? $loop->nearestDistance((float) $row['lat'], (float) $row['lng'])
                        : $this->rng->nextFloat() * $loop->length;
                    $bike->startLoop($at);
                }
                continue;
            }
            if ($rented && !$bike->rented) {
                $bike->rented = true;
                if ($bike->mode() === 'park') {
                    $bike->startLoop();
                }
            } elseif (!$rented && $bike->rented) {
                $bike->rented = false;
                $bike->finishAndPark();
            }
        }
        foreach (array_keys($this->bikes) as $unitId) {
            if (!isset($seen[$unitId])) {
                unset($this->bikes[$unitId], $this->sinceSent[$unitId]);
            }
        }
    }

    /** Ganti koneksi DB (setelah DB restart: koneksi lama "server has gone away"). */
    public function useDb(PDO $db): void
    {
        $this->db = $db;
    }

    /** Ambil skenario pending dari sim_control lalu terapkan. */
    public function pollScenarios(): void
    {
        $rows = $this->db->query(
            "SELECT id, scenario, unit_id FROM sim_control WHERE status = 'pending' ORDER BY id LIMIT 10",
        )->fetchAll();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $scenario = (string) $row['scenario'];
            if ($scenario === 'reset') {
                foreach ($this->bikes as $unitId => $bike) {
                    $bike->reset();
                    if (isset($this->running[$unitId])) {
                        $this->markScenario($this->running[$unitId], 'done');
                        unset($this->running[$unitId]);
                    }
                }
                $this->markScenario($id, 'done');
                ++$this->stats['scenarios'];
                continue;
            }
            $bike = $row['unit_id'] !== null ? ($this->bikes[(int) $row['unit_id']] ?? null) : $this->pickBike($scenario);
            if ($bike === null || !Scenarios::apply($scenario, $bike, $this->routes)) {
                Log::warn('sim_scenario_skipped', ['id' => $id, 'scenario' => $scenario]);
                $this->markScenario($id, 'done');
                continue;
            }
            if (isset($this->running[$bike->unitId])) {
                $this->markScenario($this->running[$bike->unitId], 'done');
            }
            $this->running[$bike->unitId] = $id;
            $this->markScenario($id, $bike->scenarioDone ? 'done' : 'running');
            if ($bike->scenarioDone) {
                unset($this->running[$bike->unitId]);
            }
            ++$this->stats['scenarios'];
        }
    }

    private function pickBike(string $scenario): ?Bike
    {
        $candidates = array_values(array_filter(
            $this->bikes,
            static fn(Bike $b): bool => $scenario === 'sinyal_kembali' ? $b->silent : ($b->rented && !$b->silent && $b->scenario === null),
        ));

        return $candidates[0] ?? null;
    }

    private function finishScenario(int $unitId): void
    {
        $this->markScenario($this->running[$unitId], 'done');
        unset($this->running[$unitId]);
        $bike = $this->bikes[$unitId];
        if (!$bike->silent) {
            $bike->scenario = null;
        }
    }

    private function markScenario(int $id, string $status): void
    {
        $this->db->prepare('UPDATE sim_control SET status = ? WHERE id = ?')->execute([$status, $id]);
    }

    /**
     * Ringkasan 1 baris lalu reset statistik.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $modes = ['jalan' => 0, 'parkir' => 0, 'senyap' => 0, 'mesin_mati' => 0];
        foreach ($this->bikes as $b) {
            $key = $b->silent ? 'senyap' : ($b->engineCut ? 'mesin_mati' : ($b->mode() === 'park' ? 'parkir' : 'jalan'));
            ++$modes[$key];
        }
        $out = $this->stats + $modes;
        $this->stats = array_map(static fn(): int => 0, $this->stats);

        return $out;
    }
}
