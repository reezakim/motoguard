<?php

declare(strict_types=1);

namespace MotoGuard\Domain\Ingest;

/**
 * Normalisasi dua format ke Packet:
 *  1. query/form OsmAnd: id|deviceid, lat, lon, timestamp, speed (knot), bearing|heading, altitude, accuracy, batt, charge
 *  2. JSON Traccar Client: {device_id, location:{timestamp, coords:{latitude, longitude, speed (m/s), heading, ...},
 *     battery:{level 0..1, is_charging}, is_moving}}
 * Melempar InvalidPacket dengan daftar field yang salah.
 */
final class OsmandParser
{
    public const KNOT_TO_KMH = 1.852;
    public const MPS_TO_KMH = 3.6;
    public const MAX_FUTURE_SEC = 300;

    private const KNOWN = ['id', 'deviceid', 'lat', 'lon', 'timestamp', 'speed', 'bearing', 'heading',
        'accuracy', 'batt', 'charge', 'ignition', '_csrf'];

    /** @param array<string, mixed> $params gabungan query + body (form atau JSON terurai) */
    public static function parse(array $params, \DateTimeImmutable $now): Packet
    {
        return isset($params['location']) && is_array($params['location'])
            ? self::fromJson($params, $now)
            : self::fromQuery($params, $now);
    }

    /** @param array<string, mixed> $p */
    private static function fromQuery(array $p, \DateTimeImmutable $now): Packet
    {
        $attrs = [];
        foreach ($p as $k => $v) {
            if (!in_array($k, self::KNOWN, true) && is_scalar($v)) {
                $attrs[(string) $k] = self::scalar((string) $v);
            }
        }
        if (isset($p['ignition'])) {
            $attrs['ignition'] = self::bool($p['ignition']);
        }

        return self::build(
            self::str($p['id'] ?? $p['deviceid'] ?? null),
            $p['lat'] ?? null,
            $p['lon'] ?? null,
            $p['timestamp'] ?? null,
            self::num($p['speed'] ?? null) * self::KNOT_TO_KMH,
            $p['bearing'] ?? $p['heading'] ?? null,
            isset($p['batt']) && is_numeric($p['batt']) ? (float) $p['batt'] : null,
            isset($p['charge']) ? self::bool($p['charge']) : null,
            isset($p['ignition']) ? self::bool($p['ignition']) : null,
            $p['accuracy'] ?? null,
            $attrs,
            $now,
        );
    }

    /** @param array<string, mixed> $p */
    private static function fromJson(array $p, \DateTimeImmutable $now): Packet
    {
        /** @var array<string, mixed> $loc */
        $loc = $p['location'];
        $c = is_array($loc['coords'] ?? null) ? $loc['coords'] : [];
        $b = is_array($loc['battery'] ?? null) ? $loc['battery'] : [];
        $attrs = [];
        foreach (['altitude' => $c['altitude'] ?? null, 'is_moving' => $loc['is_moving'] ?? null,
            'event' => $loc['event'] ?? null] as $k => $v) {
            if ($v !== null && is_scalar($v)) {
                $attrs[$k] = $v;
            }
        }
        $level = isset($b['level']) && is_numeric($b['level']) ? (float) $b['level'] : null;
        $speed = self::num($c['speed'] ?? null);

        return self::build(
            self::str($p['device_id'] ?? null),
            $c['latitude'] ?? null,
            $c['longitude'] ?? null,
            $loc['timestamp'] ?? null,
            max(0.0, $speed) * self::MPS_TO_KMH,
            $c['heading'] ?? null,
            $level === null ? null : ($level <= 1 ? $level * 100 : $level),
            isset($b['is_charging']) ? self::bool($b['is_charging']) : null,
            null,
            $c['accuracy'] ?? null,
            $attrs,
            $now,
        );
    }

    /** @param array<string, mixed> $attrs */
    private static function build(
        string $id,
        mixed $lat,
        mixed $lng,
        mixed $ts,
        float $speedKmh,
        mixed $heading,
        ?float $battery,
        ?bool $charging,
        ?bool $ignition,
        mixed $accuracy,
        array $attrs,
        \DateTimeImmutable $now,
    ): Packet {
        $err = [];
        if ($id === '' || strlen($id) > 64 || preg_match('/^[\w.:-]+$/', $id) !== 1) {
            $err['id'] = 'id perangkat wajib (huruf/angka, maks 64).';
        }
        if (!is_numeric($lat) || (float) $lat < -90 || (float) $lat > 90) {
            $err['lat'] = 'lat harus angka -90..90.';
        }
        if (!is_numeric($lng) || (float) $lng < -180 || (float) $lng > 180) {
            $err['lon'] = 'lon harus angka -180..180.';
        }
        $at = self::time($ts, $now);
        if ($at === null) {
            $err['timestamp'] = 'timestamp tidak dikenali (epoch detik/ms atau ISO 8601).';
        } elseif ($at->getTimestamp() - $now->getTimestamp() > self::MAX_FUTURE_SEC) {
            $err['timestamp'] = 'timestamp lebih dari 5 menit di masa depan.';
        }
        if ($err !== [] || $at === null) {
            throw new InvalidPacket($err);
        }

        return new Packet(
            $id,
            $at,
            round((float) $lat, 6),
            round((float) $lng, 6),
            (int) min(500, max(0, round($speedKmh))),
            is_numeric($heading) ? ((int) round((float) $heading) % 360 + 360) % 360 : 0,
            $battery === null ? null : (int) max(0, min(100, round($battery))),
            $charging,
            $ignition,
            is_numeric($accuracy) ? (int) max(0, min(65535, round((float) $accuracy))) : null,
            $attrs,
        );
    }

    /** Epoch detik / milidetik, atau ISO 8601. Kosong → sekarang. */
    public static function time(mixed $ts, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $utc = new \DateTimeZone('UTC');
        if ($ts === null || $ts === '') {
            return $now;
        }
        if (is_numeric($ts)) {
            $n = (float) $ts;
            $ms = $n > 1e11 ? $n : $n * 1000;
            if ($ms <= 0) {
                return null;
            }
            $sec = (int) floor($ms / 1000);
            $frac = (int) round($ms - $sec * 1000);

            return (new \DateTimeImmutable('@' . $sec))->setTimezone($utc)->modify("+{$frac} milliseconds");
        }
        if (!is_string($ts)) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($ts, $utc))->setTimezone($utc);
        } catch (\Exception) {
            return null;
        }
    }

    private static function str(mixed $v): string
    {
        return is_scalar($v) ? trim((string) $v) : '';
    }

    private static function num(mixed $v): float
    {
        return is_numeric($v) ? max(0.0, (float) $v) : 0.0;
    }

    private static function bool(mixed $v): bool
    {
        return is_bool($v) ? $v : in_array(strtolower(trim((string) (is_scalar($v) ? $v : ''))), ['1', 'true', 'yes', 'on'], true);
    }

    private static function scalar(string $v): string|int|float|bool
    {
        return match (true) {
            in_array(strtolower($v), ['true', 'false'], true) => strtolower($v) === 'true',
            is_numeric($v) => str_contains($v, '.') ? (float) $v : (int) $v,
            default => mb_substr($v, 0, 200),
        };
    }
}
