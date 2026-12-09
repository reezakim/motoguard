<?php

declare(strict_types=1);

namespace MotoGuard\Domain;

/**
 * Ketersediaan unit. Bentrok jika `mulaiBaru < akhirLama AND akhirBaru > mulaiLama`
 * (tepat bersambung = tidak bentrok). Sewa batal/selesai tidak dihitung. Sewa aktif yang
 * sudah lewat jadwal kembali (telat) memblok terus sampai unit benar-benar dikembalikan.
 */
final class Availability
{
    public const BLOCKING = ['dipesan', 'aktif'];

    public static function overlaps(\DateTimeImmutable $aStart, \DateTimeImmutable $aEnd, \DateTimeImmutable $bStart, \DateTimeImmutable $bEnd): bool
    {
        return $aStart < $bEnd && $aEnd > $bStart;
    }

    /** Akhir efektif untuk cek bentrok: sewa aktif yang telat belum diketahui kapan kembali → terbuka. */
    public static function effectiveEnd(string $status, \DateTimeImmutable $end, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::isLate($status, $end, $now) ? new \DateTimeImmutable('9999-12-31', new \DateTimeZone('UTC')) : $end;
    }

    public static function isLate(string $status, \DateTimeImmutable $end, \DateTimeImmutable $now): bool
    {
        return $status === 'aktif' && $end < $now;
    }

    /**
     * @template T of array{status: string, start_at: \DateTimeImmutable, end_at: \DateTimeImmutable}
     *
     * @param list<T> $rentals
     *
     * @return list<T> sewa yang bentrok dengan [start, end)
     */
    public static function conflicts(array $rentals, \DateTimeImmutable $start, \DateTimeImmutable $end, \DateTimeImmutable $now): array
    {
        $out = [];
        foreach ($rentals as $r) {
            if (!in_array($r['status'], self::BLOCKING, true)) {
                continue;
            }
            if (self::overlaps($start, $end, $r['start_at'], self::effectiveEnd($r['status'], $r['end_at'], $now))) {
                $out[] = $r;
            }
        }

        return $out;
    }

    /** Waktu lokal WIB dari input `datetime-local` → UTC. */
    public static function fromLocal(string $value): ?\DateTimeImmutable
    {
        $v = trim($value);
        foreach (['!Y-m-d\TH:i', '!Y-m-d\TH:i:s', '!Y-m-d H:i', '!Y-m-d'] as $f) {
            $d = \DateTimeImmutable::createFromFormat($f, $v, new \DateTimeZone('Asia/Jakarta'));
            if ($d !== false && \DateTimeImmutable::getLastErrors() === false) {
                return $d->setTimezone(new \DateTimeZone('UTC'));
            }
        }

        return null;
    }

    /** UTC → nilai `datetime-local` WIB. */
    public static function toLocal(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d\TH:i');
    }
}
