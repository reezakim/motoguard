<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

/** Efek skenario demo (SIMULATOR.md §Skenario) terhadap satu motor. */
final class Scenarios
{
    public const NAMES = ['luar_zona', 'ngebut', 'telat', 'curi_cabut_aki', 'sinyal_kembali', 'reset'];

    /** @param array<string, Route> $routes */
    public static function apply(string $name, Bike $bike, array $routes): bool
    {
        switch ($name) {
            case 'luar_zona':
                if (!isset($routes['keluar-padalarang'], $routes['pulang-padalarang'])) {
                    return false;
                }
                $bike->follow([$routes['keluar-padalarang'], 180.0, $routes['pulang-padalarang']], $name);
                // Gas 55–65 km/j: lebih cepat sampai batas, tetap di bawah ambang ngebut (70).
                $bike->speedUp(420.0, 55, 65);

                return true;
            case 'ngebut':
                // Efek berjalan 60 dtk di Bike; baris sim_control langsung ditandai selesai.
                $bike->speedUp(60.0);
                $bike->scenario = $name;
                $bike->scenarioDone = true;

                return true;
            case 'telat':
                // end_at sewa diubah oleh endpoint demo di app (S5); motor tetap jalan.
                $bike->scenario = $name;
                $bike->scenarioDone = true;

                return true;
            case 'curi_cabut_aki':
                if (!isset($routes['keluar-padalarang'])) {
                    return false;
                }
                $bike->follow([$routes['keluar-padalarang']], $name);
                $bike->speedUp(3600.0, 70, 90);
                $bike->cutPowerIn(40.0);

                return true;
            case 'sinyal_kembali':
                if (!$bike->silent) {
                    return false;
                }
                $bike->reappear();
                $bike->scenarioDone = true;

                return true;
            default:
                return false;
        }
    }
}
