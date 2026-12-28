<?php

declare(strict_types=1);

// php bin/create-user.php --email=a@b.c --name="Nama" [--role=admin|petugas]
// php bin/create-user.php --email=a@b.c --delete   (hapus user)
// Kata sandi dibaca dari env NEW_USER_PASSWORD atau ditanyakan (tanpa echo). Jika email ada → sandi diperbarui.
use MotoGuard\Auth\Auth;
use MotoGuard\Support\Db;

require dirname(__DIR__) . '/vendor/autoload.php';

$o = getopt('', ['email:', 'name:', 'role::', 'delete']);
$email = strtolower(trim((string) ($o['email'] ?? '')));
if (isset($o['delete'])) {
    $st = Db::connect()->prepare('DELETE FROM users WHERE email = ?');
    $st->execute([$email]);
    fwrite(STDOUT, "User {$email} dihapus: {$st->rowCount()}.\n");
    exit(0);
}
$name = trim((string) ($o['name'] ?? ''));
$role = (string) ($o['role'] ?? 'petugas');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || !in_array($role, ['admin', 'petugas'], true)) {
    fwrite(STDERR, "Pakai: php bin/create-user.php --email=... --name=... [--role=admin|petugas]\n");
    exit(2);
}
$pass = getenv('NEW_USER_PASSWORD') ?: '';
if ($pass === '') {
    fwrite(STDOUT, 'Kata sandi: ');
    shell_exec('stty -echo 2>/dev/null');
    $pass = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
}
if (strlen($pass) < 10) {
    fwrite(STDERR, "Kata sandi minimal 10 karakter.\n");
    exit(2);
}
$db = Db::connect();
$db->prepare(
    'INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE name = VALUES(name), password_hash = VALUES(password_hash), role = VALUES(role)',
)->execute([$email, $name, Auth::hash($pass), $role]);
fwrite(STDOUT, "User {$email} ({$role}) tersimpan.\n");
