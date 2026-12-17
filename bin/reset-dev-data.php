#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Reset terkontrol data bisnis demo/pengembangan (khusus lingkungan development!).
 * - GAGAL TERTUTUP apabila APP_ENV=prod atau tanpa flag --confirm-dev-reset.
 * - Tidak melakukan DROP TABLE dan tidak menghapus `schema_migrations` maupun `branch_settings`.
 * - Menghapus data sesuai urutan foreign key (child -> parent).
 * - Secara default mempertahankan akun admin non-demo (gunakan --wipe-users untuk menghapus semua akun termasuk admin,
 *   lalu buat admin pertama via `php bin/bootstrap-admin.php`).
 *
 * Pemakaian:
 *   php bin/reset-dev-data.php --confirm-dev-reset [--wipe-users] [--db=motoguard]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use MotoGuard\App;
use MotoGuard\Support\Db;

$opts = getopt('', ['confirm-dev-reset', 'wipe-users', 'db::']);
if (App::isProd()) {
    fwrite(STDERR, "DITOLAK (fail-closed): reset data dilarang keras pada APP_ENV=prod.\n");
    exit(2);
}
if (!isset($opts['confirm-dev-reset'])) {
    fwrite(STDERR, "Pemakaian: php bin/reset-dev-data.php --confirm-dev-reset [--wipe-users] [--db=nama_db]\n");
    exit(2);
}

$wipeUsers = isset($opts['wipe-users']);
$dbName = is_string($opts['db'] ?? null) && $opts['db'] !== '' ? $opts['db'] : null;
$pdo = Db::connect($dbName);

$existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$hasTable = static fn(string $t): bool => in_array($t, $existingTables, true);

// Urutan hapus anak -> induk agar integritas foreign key terjaga tanpa DROP TABLE.
$orderedDelete = [
    'alert_actions',
    'alerts',
    'risk_events',
    'rentals',
    'commands',
    'sim_control',
    'unit_live',
    'devices',
    'units',
    'renter_documents',
    'renter_locations',
    'renter_private_data',
    'consent_records',
    'audit_logs',
    'login_attempts',
    'zones',
];

$removed = [];

// `positions` bisa berisi ratusan ribu baris simulator dan tidak dirujuk FK mana pun -> TRUNCATE cepat.
if ($hasTable('positions')) {
    $removed['positions'] = (int) $pdo->query('SELECT COUNT(*) FROM positions')->fetchColumn();
    $pdo->exec('TRUNCATE TABLE positions');
}

$pdo->beginTransaction();
try {
    foreach ($orderedDelete as $table) {
        if (!$hasTable($table)) {
            continue;
        }
        $removed[$table] = (int) $pdo->exec("DELETE FROM `{$table}`");
    }

    if ($hasTable('users')) {
        if ($wipeUsers) {
            if ($hasTable('user_recovery_codes')) {
                $removed['user_recovery_codes'] = (int) $pdo->exec('DELETE FROM user_recovery_codes');
            }
            if ($hasTable('user_mfa')) {
                $removed['user_mfa'] = (int) $pdo->exec('DELETE FROM user_mfa');
            }
            $removed['users'] = (int) $pdo->exec('DELETE FROM users');
        } else {
            // Hapus semua akun penyewa & akun petugas demo (`ui@motoguard.test`); pertahankan akun admin terotorisasi.
            $removed['users'] = (int) $pdo->exec("DELETE FROM users WHERE role = 'penyewa' OR email = 'ui@motoguard.test'");
        }
    }

    if ($hasTable('renters')) {
        $removed['renters'] = (int) $pdo->exec('DELETE FROM renters');
    }

    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "GAGAL reset data: {$e->getMessage()}\n");
    exit(1);
}

// Reset AUTO_INCREMENT agar pendaftaran pertama dimulai bersih dari 1 (tanpa mengubah struktur tabel).
foreach (['alert_actions', 'alerts', 'risk_events', 'rentals', 'commands', 'sim_control', 'units', 'renter_documents', 'renter_locations', 'consent_records', 'audit_logs', 'login_attempts', 'zones', 'renters'] as $t) {
    if ($hasTable($t)) {
        $pdo->exec("ALTER TABLE `{$t}` AUTO_INCREMENT = 1");
    }
}

$remainingAdmins = $hasTable('users') ? (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() : 0;
fwrite(STDOUT, json_encode([
    'ok' => true,
    'removed' => $removed,
    'remaining_admins' => $remainingAdmins,
], JSON_UNESCAPED_SLASHES) . "\n");
