#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Bootstrap aman akun admin pertama melalui CLI.
 * - Tidak memakai kredensial default; kata sandi wajib diberikan secara eksplisit (min 12 karakter).
 * - Mencegah pembuatan akun admin tambahan secara tidak sah: gagal tertutup apabila sudah ada akun role `admin`.
 *
 * Pemakaian:
 *   ADMIN_BOOTSTRAP_PASSWORD='...' php bin/bootstrap-admin.php --email=admin@domain.com --name="Admin Utama" [--db=motoguard]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use MotoGuard\Auth\Auth;
use MotoGuard\Support\Db;

$o = getopt('', ['email:', 'name:', 'db::']);
$email = strtolower(trim((string) ($o['email'] ?? '')));
$name = trim((string) ($o['name'] ?? ''));
$dbName = is_string($o['db'] ?? null) && $o['db'] !== '' ? $o['db'] : null;

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
    fwrite(STDERR, "Pakai: php bin/bootstrap-admin.php --email=admin@domain.com --name=\"Nama Admin\" [--db=motoguard]\n");
    exit(2);
}

$db = Db::connect($dbName);
$existingAdmins = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
if ($existingAdmins > 0) {
    fwrite(STDERR, "DITOLAK: akun admin sudah ada ({$existingAdmins}). Bootstrap hanya diizinkan untuk admin pertama.\n");
    exit(3);
}

$pass = getenv('ADMIN_BOOTSTRAP_PASSWORD') ?: '';
if ($pass === '') {
    if (!function_exists('posix_isatty') || !posix_isatty(STDIN)) {
        fwrite(STDERR, "DITOLAK: berikan kata sandi melalui env ADMIN_BOOTSTRAP_PASSWORD atau terminal interaktif.\n");
        exit(2);
    }
    fwrite(STDOUT, 'Kata sandi admin (min 12 karakter): ');
    shell_exec('stty -echo 2>/dev/null');
    $pass = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
}

if (mb_strlen($pass) < 12) {
    fwrite(STDERR, "DITOLAK: kata sandi admin minimal 12 karakter.\n");
    exit(2);
}

$st = $db->prepare('SELECT id FROM users WHERE email = ?');
$st->execute([$email]);
if ($st->fetchColumn() !== false) {
    fwrite(STDERR, "DITOLAK: email sudah terdaftar.\n");
    exit(4);
}

$db->prepare("INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, 'admin')")
    ->execute([$email, $name, Auth::hash($pass)]);
$id = (int) $db->lastInsertId();

fwrite(STDOUT, "Admin pertama berhasil dibuat (id={$id}, role=admin).\n");
