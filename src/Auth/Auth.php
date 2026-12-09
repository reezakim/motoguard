<?php

declare(strict_types=1);

namespace MotoGuard\Auth;

use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Http\Session\SessionStore;
use MotoGuard\Support\Clock;
use PDO;

/** Login berbasis sesi + rate limit 5 gagal / 15 menit per IP atau per email. */
final class Auth
{
    public const MAX_FAILS = 5;
    public const WINDOW_SEC = 15 * 60;

    /** @var array<string, mixed>|null */
    private ?array $cached = null;

    public function __construct(
        private PDO $db,
        private SessionStore $session,
        private Clock $clock,
    ) {}

    /**
     * @return array<string, mixed> user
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
        if (!password_verify($password, $hash) || !is_array($user)) {
            $this->db->prepare('INSERT INTO login_attempts (ip, email, at) VALUES (?, ?, ?)')
                ->execute([$ip, $email, $this->now()]);
            throw HttpException::validation(['password' => 'Email atau kata sandi salah.'], 'Email atau kata sandi salah.');
        }
        if (password_needs_rehash($hash, PASSWORD_ARGON2ID)) {
            $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([self::hash($password), $user['id']]);
        }
        $this->db->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?')->execute([$email, $ip]);
        $this->session->regenerate();
        $this->session->set('user_id', (int) $user['id']);
        $this->cached = $user;

        return $user;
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
        $st = $this->db->prepare('SELECT id, email, name, role FROM users WHERE id = ?');
        $st->execute([$id]);
        $u = $st->fetch();

        return $this->cached = is_array($u) ? $u : null;
    }

    public function logout(): void
    {
        $this->cached = null;
        $this->session->destroy();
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

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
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
