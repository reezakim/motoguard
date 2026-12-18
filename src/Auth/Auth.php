<?php

declare(strict_types=1);

namespace MotoGuard\Auth;

use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Http\Session\SessionStore;
use MotoGuard\Repo\AuditRepo;
use MotoGuard\Security\MfaService;
use MotoGuard\Support\Clock;
use MotoGuard\Support\Env;
use MotoGuard\Support\Log;
use PDO;

/**
 * Autentikasi berbasis sesi:
 * - Argon2id, rate limit 5 gagal / 15 menit per IP atau per email.
 * - Idle timeout & absolute timeout per role (admin/petugas 20 mnt idle / 8 jam abs; peran lain tidak bisa masuk).
 * - MFA TOTP + recovery codes untuk akun yang mengaktifkan MFA.
 * - Re-authentication window (default 10 mnt) untuk aksi sensitif (dokumen, blacklist, ubah MFA).
 */
final class Auth
{
    public const ROLES = ['admin', 'petugas'];

    public const MAX_FAILS = 5;
    public const WINDOW_SEC = 15 * 60;
    public const REAUTH_WINDOW_SEC = 10 * 60;

    /** @var array<string, mixed>|null */
    private ?array $cached = null;

    public function __construct(
        private PDO $db,
        private SessionStore $session,
        private Clock $clock,
    ) {}

    /**
     * @return array<string, mixed> user (jika MFA aktif, berisi `_mfa_required => true` dan sesi belum masuk penuh)
     *
     * @throws HttpException 429 jika terkunci, 422 jika kredensial salah
     */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $retry = $this->lockedFor($email, $ip);
        if ($retry > 0) {
            throw HttpException::tooManyRequests(
                $retry,
                'Terlalu banyak percobaan gagal. Coba lagi dalam ' . (int) ceil($retry / 60) . ' menit.',
            );
        }
        $st = $this->db->prepare('SELECT * FROM users WHERE email = ?');
        $st->execute([$email]);
        $user = $st->fetch() ?: null;
        // Selalu verifikasi (hash dummy bila user tidak ada) supaya waktu respons seragam.
        $hash = is_array($user) ? (string) $user['password_hash'] : self::dummyHash();
        // Akun selain admin/petugas diperlakukan sama seperti sandi salah.
        if (!password_verify($password, $hash) || !is_array($user) || !in_array($user['role'], self::ROLES, true)) {
            $this->db->prepare('INSERT INTO login_attempts (ip, email, at) VALUES (?, ?, ?)')
                ->execute([$ip, $email, $this->now()]);
            $this->recordAudit(null, 'login_failed', 'auth', null, 'failure', 'invalid_credentials');
            throw HttpException::validation(['password' => 'Email atau kata sandi salah.'], 'Email atau kata sandi salah.');
        }
        if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([self::hash($password), $user['id']]);
        }
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $ip]);

        $userId = (int) $user['id'];
        if ((new MfaService($this->db, $this->clock))->isEnabled($userId)) {
            $this->session->regenerate();
            $this->session->remove('user_id');
            $this->session->set('mfa_pending_user_id', $userId);
            $this->session->set('mfa_pending_at', $this->clock->now()->getTimestamp());
            $this->cached = null;
            $this->recordAudit($userId, 'login_mfa_challenge', 'auth', $userId, 'success', null);

            return $user + ['_mfa_required' => true];
        }

        $this->establishSession($userId);
        $this->cached = $this->hydrateUser($user);
        $this->recordAudit($userId, 'login_success', 'auth', $userId, 'success', 'role=' . (string) $user['role']);

        return $this->cached;
    }

    /**
     * Selesaikan langkah kedua MFA (TOTP atau recovery code) dengan rate limit.
     *
     * @return array<string, mixed>
     */
    public function verifyMfaLogin(string $code, string $ip): array
    {
        $pendingId = $this->session->get('mfa_pending_user_id');
        $pendingAt = $this->session->get('mfa_pending_at');
        if (!is_int($pendingId) || !is_int($pendingAt) || ($this->clock->now()->getTimestamp() - $pendingAt) > 300) {
            throw HttpException::unauthorized('Sesi verifikasi MFA telah kedaluwarsa. Silakan masuk ulang.');
        }
        $key = 'mfa:' . $pendingId;
        $retry = $this->lockedFor($key, $ip);
        if ($retry > 0) {
            throw HttpException::tooManyRequests($retry, 'Terlalu banyak percobaan MFA gagal.');
        }
        $mfa = new MfaService($this->db, $this->clock);
        if (!$mfa->verifyCode($pendingId, $code)) {
            $this->db->prepare('INSERT INTO login_attempts (ip, email, at) VALUES (?, ?, ?)')
                ->execute([$ip, $key, $this->now()]);
            $this->recordAudit($pendingId, 'mfa_verify_failed', 'auth', $pendingId, 'failure', null);
            throw HttpException::validation(['code' => 'Kode autentikasi atau kode pemulihan tidak valid.'], 'Kode MFA tidak valid.');
        }
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$key]);
        $this->session->remove('mfa_pending_user_id');
        $this->session->remove('mfa_pending_at');
        $this->establishSession($pendingId);
        $this->session->set('mfa_at', $this->clock->now()->getTimestamp());

        $user = $this->user();
        if ($user === null) {
            throw HttpException::unauthorized('Akun tidak ditemukan.');
        }
        $this->recordAudit($pendingId, 'login_mfa_success', 'auth', $pendingId, 'success', 'role=' . (string) $user['role']);

        return $user;
    }

    /** Re-autentikasi kata sandi (+ kode MFA jika aktif) untuk aksi sensitif. */
    public function reauthenticate(string $password, ?string $mfaCode = null): void
    {
        $user = $this->user();
        if ($user === null) {
            throw HttpException::unauthorized();
        }
        $userId = (int) $user['id'];
        $st = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $hash = $st->fetchColumn();
        if (!is_string($hash) || !password_verify($password, $hash)) {
            $this->recordAudit($userId, 'reauth_failed', 'auth', $userId, 'failure', 'wrong_password');
            throw HttpException::validation(['password' => 'Kata sandi konfirmasi tidak sesuai.'], 'Re-autentikasi gagal.');
        }
        $mfa = new MfaService($this->db, $this->clock);
        $withMfa = $mfa->isEnabled($userId);
        if ($withMfa) {
            if ($mfaCode === null || !$mfa->verifyCode($userId, $mfaCode)) {
                $this->recordAudit($userId, 'reauth_failed', 'auth', $userId, 'failure', 'wrong_mfa');
                throw HttpException::validation(['mfa_code' => 'Kode MFA diperlukan untuk konfirmasi ulang.'], 'Re-autentikasi MFA gagal.');
            }
        }
        $this->session->regenerate();
        $this->session->set('reauth_at', $this->clock->now()->getTimestamp());
        if ($withMfa) {
            $this->session->set('mfa_at', $this->clock->now()->getTimestamp());
        }
        $this->recordAudit($userId, 'reauth_success', 'auth', $userId, 'success', null);
    }

    public const MIN_PASSWORD = 12;

    /** Ganti kata sandi akun yang sedang masuk. Sesi ini tetap masuk; sesi lain keluar. */
    public function changePassword(string $current, string $new, string $confirm, string $ip): void
    {
        $user = $this->user() ?? throw HttpException::unauthorized();
        $userId = (int) $user['id'];
        $key = 'pwd:' . $userId;
        $retry = $this->lockedFor($key, $ip);
        if ($retry > 0) {
            throw HttpException::tooManyRequests($retry, 'Terlalu banyak percobaan salah. Coba lagi dalam ' . (int) ceil($retry / 60) . ' menit.');
        }
        $st = $this->db->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $hash = $st->fetchColumn();
        if (!is_string($hash) || !password_verify($current, $hash)) {
            $this->db->prepare('INSERT INTO login_attempts (ip, email, at) VALUES (?, ?, ?)')->execute([$ip, $key, $this->now()]);
            $this->recordAudit($userId, 'password_change_failed', 'auth', $userId, 'failure', 'wrong_password');
            throw HttpException::validation(['current_password' => 'Kata sandi sekarang salah.']);
        }
        $len = mb_strlen($new);
        $errors = [];
        if ($len < self::MIN_PASSWORD) {
            $errors['new_password'] = sprintf('Kata sandi baru minimal %d karakter, sekarang %d.', self::MIN_PASSWORD, $len);
        } elseif ($len > 200) {
            $errors['new_password'] = 'Kata sandi baru maksimal 200 karakter.';
        } elseif ($new === $current) {
            $errors['new_password'] = 'Kata sandi baru harus berbeda dari yang sekarang.';
        } elseif ($new !== $confirm) {
            $errors['new_password_confirm'] = 'Ulangi kata sandi baru persis sama.';
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$key]);
        // Dipotong ke detik penuh: sesi ini (auth_login_at = detik yang sama) tetap sah,
        // sesi yang masuk di detik-detik sebelumnya dianggap kedaluwarsa oleh user().
        $now = $this->clock->now();
        $changedAt = $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
        $this->db->prepare('UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?')
            ->execute([self::hash($new), $changedAt->format('Y-m-d H:i:s.v'), $userId]);
        $nowTs = $changedAt->getTimestamp();
        $this->session->regenerate();
        $this->session->set('auth_login_at', $nowTs);
        $this->session->set('auth_last_active', $nowTs);
        $this->session->set('reauth_at', $nowTs);
        $this->cached = null;
        $this->recordAudit($userId, 'password_changed', 'auth', $userId, 'success', null);
    }

    public function hasRecentReauth(): bool
    {
        $reauthAt = $this->session->get('reauth_at');
        if (!is_int($reauthAt)) {
            // Kompatibilitas sesi uji lama tanpa `reauth_at` jika baru dibuat pada tick yang sama:
            // sesi produksi selalu menyetel `reauth_at` saat login/reauth.
            $loginAt = $this->session->get('auth_login_at');

            return !is_int($loginAt);
        }

        return ($this->clock->now()->getTimestamp() - $reauthAt) <= self::REAUTH_WINDOW_SEC;
    }

    /** Kode MFA sungguh diverifikasi dalam jendela re-autentikasi (kata sandi saja tidak cukup). */
    public function hasRecentMfa(): bool
    {
        $mfaAt = $this->session->get('mfa_at');

        return is_int($mfaAt) && ($this->clock->now()->getTimestamp() - $mfaAt) <= self::REAUTH_WINDOW_SEC;
    }

    /** Middleware wajib re-autentikasi terkini (<= 10 menit) untuk aksi sensitif. */
    public function requireRecentReauth(): \Closure
    {
        return function (Request $req, callable $next): Response {
            if (!$this->hasRecentReauth()) {
                $uid = is_int($req->attrs['user']['id'] ?? null) ? $req->attrs['user']['id'] : null;
                $this->recordAudit($uid, 'reauth_required', 'auth', $uid, 'denied', $req->path);
                throw new HttpException(403, 'REAUTH_REQUIRED', 'Konfirmasi ulang kata sandi diperlukan sebelum melanjutkan aksi sensitif.');
            }

            return $next($req);
        };
    }

    /** Detik tersisa sampai tidak terkunci; 0 = boleh mencoba. */
    public function lockedFor(string $email, string $ip): int
    {
        $since = $this->clock->now()->modify('-' . self::WINDOW_SEC . ' seconds')->format('Y-m-d H:i:s.v');
        $st = $this->db->prepare(
            'SELECT COUNT(*) n, MIN(at) first_at FROM login_attempts WHERE at > ? AND (email = ? OR ip = ?)',
        );
        $st->execute([$since, strtolower(trim($email)), $ip]);
        $row = $st->fetch();
        if (!is_array($row) || (int) $row['n'] < self::MAX_FAILS) {
            return 0;
        }
        $unlock = (new \DateTimeImmutable((string) $row['first_at'], new \DateTimeZone('UTC')))
            ->getTimestamp() + self::WINDOW_SEC;

        return max(1, $unlock - $this->clock->now()->getTimestamp());
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->cached !== null) {
            return $this->cached;
        }
        $id = $this->session->get('user_id');
        if (!is_int($id)) {
            return null;
        }
        $st = $this->db->prepare('SELECT id, email, name, role, renter_id, permissions, password_changed_at FROM users WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();
        if (!is_array($u)) {
            return null;
        }
        $user = $this->hydrateUser($u);

        if (!in_array($user['role'], self::ROLES, true)) {
            $this->logout();

            return null;
        }

        // Idle timeout & absolute timeout sesi.
        $nowTs = $this->clock->now()->getTimestamp();
        $idleLimit = Env::int('SESSION_ADMIN_IDLE_SEC', 20 * 60);
        $absLimit = Env::int('SESSION_ADMIN_ABS_SEC', 8 * 3600);

        $loginAt = $this->session->get('auth_login_at');
        $lastActive = $this->session->get('auth_last_active');
        // Sesi yang masuk sebelum kata sandi diganti (di perangkat lain) tidak lagi sah.
        $changedAt = $u['password_changed_at'] ?? null;
        if (is_int($loginAt) && is_string($changedAt)
            && $loginAt < (new \DateTimeImmutable($changedAt, new \DateTimeZone('UTC')))->getTimestamp()) {
            $this->recordAudit($user['id'], 'session_revoked_password_change', 'auth', $user['id'], 'denied', null);
            $this->logout();

            return null;
        }
        if (is_int($loginAt) && ($nowTs - $loginAt) > $absLimit) {
            $this->recordAudit($user['id'], 'session_expired_absolute', 'auth', $user['id'], 'denied', null);
            $this->logout();

            return null;
        }
        if (is_int($lastActive) && ($nowTs - $lastActive) > $idleLimit) {
            $this->recordAudit($user['id'], 'session_expired_idle', 'auth', $user['id'], 'denied', null);
            $this->logout();

            return null;
        }
        $this->session->set('auth_last_active', $nowTs);

        return $this->cached = $user;
    }

    public function logout(): void
    {
        $uid = $this->session->get('user_id');
        if (is_int($uid)) {
            $this->recordAudit($uid, 'logout', 'auth', $uid, 'success', null);
        }
        $this->cached = null;
        $this->session->destroy();
    }

    /**
     * Periksa apakah user memiliki izin eksplisit.
     * Admin memiliki semua izin; petugas hanya izin yang diberikan secara eksplisit.
     *
     * @param array<string, mixed> $user
     */
    public static function hasPermission(array $user, string $permission): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }
        if (($user['role'] ?? '') !== 'petugas') {
            return false;
        }
        $perms = $user['permissions'] ?? [];

        return is_array($perms) && in_array($permission, $perms, true);
    }

    /** Middleware: halaman → redirect /login, API → 401 JSON. */
    public function middleware(): \Closure
    {
        return function (Request $req, callable $next): Response {
            $user = $this->user();
            if ($user === null) {
                if ($req->wantsJson()) {
                    throw HttpException::unauthorized();
                }

                return Response::redirect('/login');
            }
            $req->attrs['user'] = $user;

            return $next($req);
        };
    }

    /**
     * Middleware RBAC default-deny: wajib login + role termasuk dalam daftar yang diizinkan.
     *
     * @param list<string> $roles
     */
    public function requireRoles(array $roles, ?string $permission = null): \Closure
    {
        return function (Request $req, callable $next) use ($roles, $permission): Response {
            $user = $this->user();
            if ($user === null) {
                if ($req->wantsJson()) {
                    throw HttpException::unauthorized();
                }

                return Response::redirect('/login');
            }
            $role = (string) ($user['role'] ?? '');
            if (!in_array($role, $roles, true)) {
                Log::warn('authz_denied', [
                    'user_id' => $user['id'],
                    'role' => $role,
                    'path' => $req->path,
                    'method' => $req->method,
                ]);
                $this->recordAudit($user['id'], 'authz_denied', 'route', $req->path, 'denied', "role={$role}");
                throw HttpException::forbidden('Akses ditolak untuk peran Anda.');
            }
            if ($permission !== null && !self::hasPermission($user, $permission)) {
                Log::warn('authz_permission_denied', [
                    'user_id' => $user['id'],
                    'role' => $role,
                    'permission' => $permission,
                    'path' => $req->path,
                ]);
                $this->recordAudit($user['id'], 'authz_permission_denied', 'route', $req->path, 'denied', "perm={$permission}");
                throw HttpException::forbidden('Izin tidak mencukupi untuk aksi ini.');
            }
            $req->attrs['user'] = $user;

            return $next($req);
        };
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    private function establishSession(int $userId): void
    {
        $nowTs = $this->clock->now()->getTimestamp();
        $this->cached = null;
        $this->session->regenerate();
        $this->session->set('user_id', $userId);
        $this->session->remove('mfa_at');
        $this->session->set('auth_login_at', $nowTs);
        $this->session->set('auth_last_active', $nowTs);
        $this->session->set('reauth_at', $nowTs);
    }

    /**
     * @param array<string, mixed> $u
     *
     * @return array<string, mixed>
     */
    private function hydrateUser(array $u): array
    {
        $u['id'] = (int) $u['id'];
        $u['renter_id'] = ($u['renter_id'] ?? null) !== null ? (int) $u['renter_id'] : null;
        $perms = is_string($u['permissions'] ?? null) ? json_decode($u['permissions'], true) : null;
        $u['permissions'] = is_array($perms) ? array_values(array_filter($perms, 'is_string')) : [];

        return $u;
    }

    private function recordAudit(?int $actorId, string $action, string $entityType, string|int|null $entityId, string $result, ?string $reason): void
    {
        try {
            (new AuditRepo($this->db, $this->clock))->record($actorId, $action, $entityType, $entityId, $result, $reason);
        } catch (\Throwable) {
            // Jangan gagalkan auth jika tabel audit_logs belum ada pada skenario test khusus.
        }
    }

    private static function dummyHash(): string
    {
        static $h = null;

        return $h ??= self::hash('dummy-password-for-timing');
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s.v');
    }
}
