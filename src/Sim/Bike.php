<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

use MotoGuard\Domain\Geo;
use Random\Randomizer;

/**
 * Satu motor palsu (murni, tanpa I/O). Rencana perjalanan = antrian "leg": rute, diam (dwell), atau parkir.
 * Kecepatan target 25–50 km/j per 200–500 m, ≤15 km/j di tikungan (>35°), berhenti 5–25 dtk tiap ±1 km,
 * akselerasi ≤8 km/j per dtk. engine_cut → berhenti dalam ±5 dtk dan tidak bisa jalan sampai restore.
 */
final class Bike
{
    public const ACCEL = 8.0;          // km/j per detik
    public const BRAKE = 10.0;         // km/j per detik (normal)
    public const CORNER_DEG = 35.0;
    public const CORNER_KMH = 15.0;
    public const LOOKAHEAD_M = 50.0;
    public const GARAGE = [-6.8915, 107.6170];

    public float $lat;
    public float $lng;
    public float $heading = 0.0;
    public float $speed = 0.0;
    public float $battery = 100.0;
    public bool $engineCut = false;
    public bool $silent = false;
    /** Aki diputus (skenario curi): charge=false. */
    public bool $powerCut = false;
    public bool $rented = false;
    public ?string $scenario = null;
    public bool $scenarioDone = false;
    /** Detik sejak terakhir bergerak (>0,5 km/j). */
    public float $sinceMoved = 1e9;

    /** @var list<array{type: string, route?: Route, loop?: bool, sec?: float}> */
    private array $legs = [];
    private float $dist = 0.0;
    private float $target = 0.0;
    private float $segLeft = 0.0;
    private float $nextStopIn;
    private float $stopLeft = 0.0;
    private float $fastLeft = 0.0;
    private float $fastTarget = 0.0;
    private float $cutBrake = self::BRAKE;
    private ?float $powerCutIn = null;
    private bool $returnHome = false;
    private bool $finalPacketPending = false;

    public function __construct(
        public readonly int $unitId,
        public readonly string $deviceId,
        public ?Route $loop,
        private Randomizer $rng,
        private int $slot = 0,
        private float $timeScale = 1.0,
    ) {
        [$this->lat, $this->lng] = $this->garageSlot();
        $this->nextStopIn = $this->rand(800, 1200);
        $this->legs = [['type' => 'park']];
    }

    // ---- rencana -------------------------------------------------------

    /** Mulai keliling rute loop dari jarak $at (meter). */
    public function startLoop(?float $at = null): void
    {
        if ($this->loop === null) {
            $this->park();

            return;
        }
        $this->returnHome = false;
        $this->legs = [['type' => 'route', 'route' => $this->loop, 'loop' => true]];
        $this->dist = $at ?? 0.0;
        $this->placeOnLeg();
    }

    public function park(): void
    {
        $this->legs = [['type' => 'park']];
        [$this->lat, $this->lng] = $this->garageSlot();
        $this->speed = 0.0;
    }

    /** Sewa selesai: selesaikan putaran (berakhir di garasi) lalu parkir. */
    public function finishAndPark(): void
    {
        if ($this->mode() === 'park') {
            return;
        }
        $this->returnHome = true;
    }

    /**
     * Jalankan rute-rute berurutan dari posisi sekarang (penghubung garis lurus bila perlu), lalu kembali normal.
     *
     * @param list<Route|float|int> $plan Route = jalan, angka = diam (detik)
     */
    public function follow(array $plan, ?string $scenario = null): void
    {
        $legs = [];
        [$lat, $lng] = [$this->lat, $this->lng];
        foreach ($plan as $step) {
            if (is_float($step) || is_int($step)) {
                $legs[] = ['type' => 'dwell', 'sec' => (float) $step];
                continue;
            }
            [$sLat, $sLng] = $step->start();
            if (Geo::haversine($lat, $lng, $sLat, $sLng) > 30) {
                $legs[] = ['type' => 'route', 'route' => Route::straight('penghubung', $lat, $lng, $sLat, $sLng), 'loop' => false];
            }
            $legs[] = ['type' => 'route', 'route' => $step, 'loop' => false];
            [$lat, $lng] = $step->end();
        }
        $this->legs = $legs === [] ? [['type' => 'dwell', 'sec' => 0.0]] : $legs;
        $this->dist = 0.0;
        $this->scenario = $scenario;
        $this->scenarioDone = false;
        $this->returnHome = false;
    }

    /** Pulang ke garasi lewat garis lurus lalu lanjut normal (loop bila disewa). */
    public function goHome(?string $scenario = null): void
    {
        [$gLat, $gLng] = self::GARAGE;
        $this->follow([Route::straight('pulang-garasi', $this->lat, $this->lng, $gLat, $gLng)], $scenario);
    }

    // ---- perintah & skenario ------------------------------------------

    public function cutEngine(): void
    {
        $this->engineCut = true;
        $this->cutBrake = max(self::BRAKE, $this->speed / 5.0);
    }

    public function restoreEngine(): void
    {
        $this->engineCut = false;
    }

    /** Ngebut selama $sec detik pada $min–$max km/j (abaikan tikungan & lampu merah). */
    public function speedUp(float $sec, float $min = 80, float $max = 95): void
    {
        $this->fastLeft = $sec;
        $this->fastTarget = $this->rand($min, $max);
    }

    /** Aki dicabut setelah $sec detik: satu paket terakhir (baterai anjlok, charge=false) lalu senyap. */
    public function cutPowerIn(float $sec): void
    {
        $this->powerCutIn = $sec;
    }

    /** Muncul lagi dari posisi terakhir ±1 km. */
    public function reappear(): void
    {
        [$this->lat, $this->lng] = Geo::offset($this->lat, $this->lng, $this->rand(300, 1000), $this->rand(0, 360));
        $this->silent = false;
        $this->powerCut = false;
        $this->fastLeft = 0.0;
        $this->goHome('sinyal_kembali');
    }

    public function reset(): void
    {
        $this->engineCut = false;
        $this->silent = false;
        $this->powerCut = false;
        $this->powerCutIn = null;
        $this->finalPacketPending = false;
        $this->fastLeft = 0.0;
        $this->stopLeft = 0.0;
        $this->battery = 100.0;
        if ($this->mode() === 'park' && !$this->rented) {
            $this->scenario = null;

            return;
        }
        $this->goHome();
        $this->scenario = null;
    }

    // ---- fisika --------------------------------------------------------

    public function tick(float $dt): void
    {
        $this->battery = max(1.0, $this->battery - $dt * $this->timeScale / 600.0);
        if ($this->powerCutIn !== null) {
            $this->powerCutIn -= $dt;
            if ($this->powerCutIn <= 0) {
                $this->powerCutIn = null;
                $this->powerCut = true;
                $this->battery = $this->rand(3, 9);
                $this->finalPacketPending = true;
            }
        }

        $leg = $this->legs[0] ?? ['type' => 'park'];
        if ($leg['type'] === 'park') {
            $this->speed = 0.0;
        } elseif ($leg['type'] === 'dwell') {
            $this->approach(0.0, $dt);
            if ($this->speed <= 0.0) {
                $this->legs[0]['sec'] = ($leg['sec'] ?? 0.0) - $dt;
                if ($this->legs[0]['sec'] <= 0) {
                    $this->nextLeg();
                }
            }
        } else {
            $this->drive($leg, $dt);
        }
        $this->sinceMoved = $this->speed > 0.5 ? 0.0 : $this->sinceMoved + $dt;
    }

    /** @param array{type: string, route?: Route, loop?: bool, sec?: float} $leg */
    private function drive(array $leg, float $dt): void
    {
        /** @var Route $route */
        $route = $leg['route'];
        $before = $this->speed;
        $this->approach($this->desiredSpeed($route, (bool) ($leg['loop'] ?? false)), $dt);
        $move = ($before + $this->speed) / 2 / 3.6 * $dt;
        $this->dist += $move;
        $this->segLeft -= $move;
        if ($this->stopLeft > 0 && $this->speed <= 0.0) {
            $this->stopLeft -= $dt;
        }
        $this->nextStopIn -= $move;
        if ($this->nextStopIn <= 0) {
            $this->nextStopIn = $this->rand(800, 1200);
            if ($this->fastLeft <= 0 && !$this->engineCut) {
                $this->stopLeft = $this->rand(5, 25);
            }
        }
        if ($this->fastLeft > 0) {
            $this->fastLeft -= $dt;
        }

        if ($this->dist >= $route->length) {
            if (($leg['loop'] ?? false) && !$this->returnHome) {
                $this->dist -= $route->length;
            } elseif ($leg['loop'] ?? false) {
                $this->park();

                return;
            } else {
                $this->nextLeg();

                return;
            }
        }
        $this->placeOnLeg();
    }

    private function desiredSpeed(Route $route, bool $loop): float
    {
        if ($this->engineCut || $this->stopLeft > 0) {
            return 0.0;
        }
        if ($this->fastLeft > 0) {
            return $this->fastTarget;
        }
        if ($this->segLeft <= 0) {
            $this->target = $this->rand(25, 50);
            $this->segLeft = $this->rand(200, 500);
        }
        $t = $this->target;
        if ($route->turnAhead($this->dist, self::LOOKAHEAD_M) > self::CORNER_DEG) {
            $t = min($t, self::CORNER_KMH);
        }
        if (!$loop && $route->length - $this->dist < 40) {
            $t = min($t, self::CORNER_KMH);
        }

        return $t;
    }

    private function approach(float $target, float $dt): void
    {
        if ($target >= $this->speed) {
            $this->speed = min($target, $this->speed + self::ACCEL * $dt);
        } else {
            $brake = $this->engineCut ? $this->cutBrake : max(self::BRAKE, ($this->speed - $target) / 3);
            $this->speed = max($target, $this->speed - $brake * $dt);
        }
    }

    private function nextLeg(): void
    {
        array_shift($this->legs);
        $this->dist = 0.0;
        if ($this->legs !== []) {
            $this->placeOnLeg();

            return;
        }
        if ($this->scenario !== null) {
            $this->scenarioDone = true;
        }
        if ($this->rented && $this->loop !== null) {
            [$gLat, $gLng] = $this->loop->start();
            if (Geo::haversine($this->lat, $this->lng, $gLat, $gLng) > 30) {
                $this->legs = [
                    ['type' => 'route', 'route' => Route::straight('ke-rute', $this->lat, $this->lng, $gLat, $gLng), 'loop' => false],
                    ['type' => 'route', 'route' => $this->loop, 'loop' => true],
                ];
                $this->placeOnLeg();
            } else {
                $this->startLoop();
            }
        } elseif (Geo::haversine($this->lat, $this->lng, self::GARAGE[0], self::GARAGE[1]) > 30) {
            $this->legs = [['type' => 'route', 'route' => Route::straight('ke-garasi', $this->lat, $this->lng, self::GARAGE[0], self::GARAGE[1]), 'loop' => false]];
            $this->placeOnLeg();
        } else {
            $this->park();
        }
    }

    private function placeOnLeg(): void
    {
        $leg = $this->legs[0] ?? null;
        if ($leg === null || $leg['type'] !== 'route') {
            return;
        }
        $p = $leg['route']->at($this->dist);
        $this->lat = $p['lat'];
        $this->lng = $p['lng'];
        $this->heading = $p['bearing'];
    }

    // ---- keluaran ------------------------------------------------------

    public function mode(): string
    {
        return $this->legs[0]['type'] ?? 'park';
    }

    public function ignition(): bool
    {
        return !$this->engineCut && !$this->powerCut && $this->mode() !== 'park';
    }

    /** Perlu kirim cepat (bergerak atau baru berhenti ≤10 dtk) vs heartbeat. */
    public function isActive(): bool
    {
        return $this->sinceMoved <= 10.0 || $this->finalPacketPending;
    }

    /**
     * Parameter OsmAnd untuk dikirim, atau null bila senyap.
     *
     * @return array<string, string>|null
     */
    public function packet(\DateTimeImmutable $now): ?array
    {
        if ($this->silent) {
            return null;
        }
        [$lat, $lng] = Geo::offset($this->lat, $this->lng, $this->rand(0, 3), $this->rand(0, 360));
        $p = [
            'id' => $this->deviceId,
            'lat' => number_format($lat, 6, '.', ''),
            'lon' => number_format($lng, 6, '.', ''),
            'timestamp' => $now->format('Uv'),
            'speed' => number_format($this->speed / 1.852, 2, '.', ''),
            'bearing' => (string) (int) round($this->heading),
            'accuracy' => (string) (int) round($this->rand(3, 8)),
            'batt' => (string) (int) round($this->battery),
            'charge' => $this->ignition() && !$this->powerCut ? 'true' : 'false',
            'ignition' => $this->ignition() ? 'true' : 'false',
        ];
        if ($this->scenario !== null) {
            $p['scenario'] = $this->scenario;
        }
        if ($this->finalPacketPending) {
            $this->finalPacketPending = false;
            $this->silent = true;
            $this->scenarioDone = true;
        }

        return $p;
    }

    /** @return array{0: float, 1: float} */
    private function garageSlot(): array
    {
        return $this->slot === 0 ? self::GARAGE : Geo::offset(self::GARAGE[0], self::GARAGE[1], 8.0, $this->slot * 45.0);
    }

    private function rand(float $min, float $max): float
    {
        return $min + ($max - $min) * $this->rng->nextFloat();
    }
}
