<?php

declare(strict_types=1);

namespace MotoGuard\Rules;

use MotoGuard\Repo\AlertRepo;
use PDO;

/** Efek perintah mesin setelah perangkat mengonfirmasi (ack ok). */
final class Engine
{
    /** @param array{id: int, device_id: string, type: string, status: string, changed: bool} $cmd */
    public static function applyAck(PDO $db, array $cmd, \DateTimeImmutable $now): void
    {
        if ($cmd['status'] !== 'done' || !$cmd['changed']) {
            return;
        }
        $st = $db->prepare("SELECT u.id, u.plate, x.id AS rental_id FROM devices d JOIN units u ON u.id = d.unit_id LEFT JOIN rentals x ON x.unit_id = u.id AND x.status = 'aktif' WHERE d.id = ?");
        $st->execute([$cmd['device_id']]);
        $u = $st->fetch();
        if ($u === false) {
            return;
        }
        $cut = $cmd['type'] === 'engine_cut';
        $ts = $now->format('Y-m-d H:i:s.v');
        if ($cut) {
            $db->prepare("UPDATE unit_live SET engine_cut = 1, live_state = 'mesin_mati_paksa', updated_at = ? WHERE unit_id = ?")->execute([$ts, $u['id']]);
        } else {
            // Status berikutnya diturunkan ulang dari paket/worker; sementara anggap parkir.
            $db->prepare("UPDATE unit_live SET engine_cut = 0, live_state = IF(live_state = 'mesin_mati_paksa', 'parkir', live_state), updated_at = ? WHERE unit_id = ?")->execute([$ts, $u['id']]);
        }
        (new AlertRepo($db))->create(
            (int) $u['id'],
            $u['rental_id'] !== null ? (int) $u['rental_id'] : null,
            $cmd['type'],
            'info',
            $cut ? "Mesin {$u['plate']} berhasil dimatikan dari jarak jauh." : "Mesin {$u['plate']} dihidupkan kembali.",
            ['command' => $cmd['id']],
            $now,
        );
    }
}
