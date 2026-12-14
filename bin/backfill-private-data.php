#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Backfill aman & idempoten kolom identitas legacy `renters` → `renter_private_data` (AES-256-GCM).
 *
 * Pemakaian:
 *   php bin/backfill-private-data.php --dry-run
 *   php bin/backfill-private-data.php --batch=100
 *   php bin/backfill-private-data.php --batch=100 --clear-legacy
 *
 * Aturan wajib:
 * - Fail-closed apabila DATA_ENCRYPTION_KEY atau APP_KEY tidak tersedia/tidak valid.
 * - Tidak pernah menulis nama, tanggal lahir, nomor HP, atau PII lain ke stdout/stderr/log.
 * - Verifikasi dekripsi round-trip sebelum mengosongkan kolom plaintext legacy.
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use MotoGuard\Repo\RenterPrivateDataRepo;
use MotoGuard\Security\Crypto;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\SystemClock;

$opts = getopt('', ['dry-run', 'clear-legacy', 'batch::', 'db::']);
$dryRun = isset($opts['dry-run']);
$clearLegacy = isset($opts['clear-legacy']);
$batchSize = max(1, min(1000, (int) ($opts['batch'] ?? 100)));
$dbName = is_string($opts['db'] ?? null) && $opts['db'] !== '' ? $opts['db'] : null;

// Fail-closed sebelum menyentuh database.
try {
    Crypto::keyFromEnv(RenterPrivateDataRepo::KEY_ENV, RenterPrivateDataRepo::CURRENT_KEY_VERSION);
    $appKey = Env::require('APP_KEY');
} catch (\Throwable $e) {
    fwrite(STDERR, "GAGAL (fail-closed): {$e->getMessage()}\n");
    exit(2);
}

$pdo = Db::connect($dbName);
$repo = new RenterPrivateDataRepo($pdo, new SystemClock(), $appKey);

$lastId = 0;
$scanned = 0;
$migrated = 0;
$verified = 0;
$cleared = 0;
$skipped = 0;

while (true) {
    $st = $pdo->prepare(
        'SELECT r.id, r.name, r.birth_date, r.gender, p.renter_id AS has_priv
         FROM renters r
         LEFT JOIN renter_private_data p ON p.renter_id = r.id
         WHERE r.id > ?
         ORDER BY r.id ASC
         LIMIT ' . $batchSize,
    );
    $st->execute([$lastId]);
    $rows = $st->fetchAll();
    if ($rows === []) {
        break;
    }

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $lastId = $id;
        ++$scanned;
        $hasPriv = $row['has_priv'] !== null;
        $hasLegacy = $row['name'] !== null || $row['birth_date'] !== null || $row['gender'] !== null;

        if (!$hasPriv) {
            if (!$hasLegacy) {
                ++$skipped;
                continue;
            }
            if ($dryRun) {
                ++$migrated;
                continue;
            }
            $repo->upsert($id, [
                'full_name' => (string) ($row['name'] ?? ''),
                'birth_date' => (string) ($row['birth_date'] ?? ''),
                'gender' => (string) ($row['gender'] ?? ''),
                'phone_number' => null,
            ]);
            ++$migrated;
            $hasPriv = true;
        }

        if (!$dryRun) {
            $dec = $repo->find($id);
            if ($dec === null || !is_string($dec['full_name'] ?? null)) {
                fwrite(STDERR, "GAGAL verifikasi dekripsi untuk renter_id={$id}\n");
                exit(3);
            }
            ++$verified;

            if ($clearLegacy && $hasLegacy) {
                $pdo->prepare('UPDATE renters SET name = NULL, birth_date = NULL, gender = NULL WHERE id = ?')->execute([$id]);
                ++$cleared;
            }
        } elseif ($clearLegacy && $hasLegacy) {
            ++$cleared;
        }
    }
}

$mode = $dryRun ? 'DRY-RUN' : 'EXEC';
fwrite(STDOUT, sprintf(
    "[%s] scanned=%d migrated=%d verified=%d cleared_legacy=%d skipped=%d\n",
    $mode,
    $scanned,
    $migrated,
    $verified,
    $cleared,
    $skipped,
));
