<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/** Titik acuan untuk kalimat alert ("dekat Padalarang"). Sama dengan waypoint SIMULATOR.md. */
final class Places
{
    public const POINTS = [
        'Garasi' => [-6.8915, 107.6170], 'Alun-alun' => [-6.9218, 107.6070], 'Gedung Sate' => [-6.9025, 107.6187],
        'Simpang Dago' => [-6.8850, 107.6135], 'Stasiun Bandung' => [-6.9147, 107.6022], 'Pasteur' => [-6.8935, 107.5850],
        'Trans Studio Mall' => [-6.9254, 107.6366], 'Buah Batu' => [-6.9480, 107.6330], 'Cibiru' => [-6.9310, 107.7170],
        'Cimahi' => [-6.8722, 107.5425], 'Padalarang' => [-6.8430, 107.4760], 'Lembang' => [-6.8117, 107.6175],
    ];

    /** "dekat Padalarang" bila ≤ 6 km dari titik acuan, selain itu koordinat. */
    public static function describe(float $lat, float $lng): string
    {
        $best = null;
        $bestD = INF;
        foreach (self::POINTS as $name => [$plat, $plng]) {
            $d = Geo::haversine($lat, $lng, $plat, $plng);
            if ($d < $bestD) {
                $bestD = $d;
                $best = $name;
            }
        }

        return $bestD <= 6000 ? "dekat {$best}" : sprintf('di %.4f, %.4f', $lat, $lng);
    }
}
