<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\App;
use MotoGuard\Auth\Auth;
use MotoGuard\Http\Request;
use MotoGuard\Http\Session\ArraySession;
use PDO;

/** /akun: ganti kata sandi sendiri; sesi lain keluar, sesi ini tetap masuk. */
final class AccountTest extends DbTestCase
{
    private const OLD = 'sandi-lama-garasi';
    private const NEW = 'motor merah di garasi depan';

    private function signIn(): void
    {
        $this->login('petugas');
        self::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = 1')->execute([Auth::hash(self::OLD)]);
        $this->session->set('auth_login_at', $this->clock->now()->getTimestamp());
    }

    /** @return array{0: int, 1: mixed} */
    private function change(string $current, string $new, ?string $confirm = null): array
    {
        return $this->api('POST', '/api/account/password', [
            'current_password' => $current, 'new_password' => $new, 'new_password_confirm' => $confirm ?? $new,
        ]);
    }

    public function testValidationMessagesExplainHowToFix(): void
    {
        $this->signIn();

        [$st, $body] = $this->change('salah', self::NEW);
        self::assertSame(422, $st);
        self::assertSame('Kata sandi sekarang salah.', $body['error']['fields']['current_password']);

        [, $body] = $this->change(self::OLD, 'pendek');
        self::assertSame('Kata sandi baru minimal 12 karakter, sekarang 6.', $body['error']['fields']['new_password']);

        [, $body] = $this->change(self::OLD, self::OLD);
        self::assertSame('Kata sandi baru harus berbeda dari yang sekarang.', $body['error']['fields']['new_password']);

        [, $body] = $this->change(self::OLD, self::NEW, self::NEW . 'x');
        self::assertSame('Ulangi kata sandi baru persis sama.', $body['error']['fields']['new_password_confirm']);

        $hash = (string) self::pdo()->query('SELECT password_hash FROM users WHERE id = 1')->fetchColumn();
        self::assertTrue(password_verify(self::OLD, $hash), 'sandi lama tetap berlaku bila gagal');
    }

    public function testChangeKeepsThisSessionAndSignsOutOthers(): void
    {
        $this->signIn();
        $other = new ArraySession();
        $other->set('user_id', 1);
        $other->set('auth_login_at', $this->clock->now()->getTimestamp() - 60);
        $otherApp = new App(static fn(): PDO => self::pdo(), $other, $this->clock);
        $get = static fn(App $app): int => $app->kernel()->handle(new Request('GET', '/api/admin/renters', [], [], ['accept' => 'application/json']))->status;
        self::assertSame(200, $get($otherApp));

        [$st] = $this->change(self::OLD, self::NEW);

        self::assertSame(200, $st);
        $row = self::pdo()->query('SELECT password_hash, password_changed_at FROM users WHERE id = 1')->fetch();
        self::assertTrue(password_verify(self::NEW, (string) $row['password_hash']));
        self::assertNotNull($row['password_changed_at']);
        self::assertSame(200, $this->api('GET', '/api/admin/renters')[0], 'sesi yang mengganti tetap masuk');
        self::assertSame(401, $get(new App(static fn(): PDO => self::pdo(), $other, $this->clock)), 'sesi lain keluar');
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'password_changed'")->fetchColumn());
        self::assertSame(1, (int) self::pdo()->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'session_revoked_password_change'")->fetchColumn());
    }

    public function testRepeatedWrongCurrentPasswordIsRateLimited(): void
    {
        $this->signIn();
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(422, $this->change('salah-' . $i, self::NEW)[0]);
        }
        self::assertSame(429, $this->change(self::OLD, self::NEW)[0]);
    }

    public function testAccountPageShowsProfileAndForm(): void
    {
        $this->signIn();
        $res = $this->app()->kernel()->handle(new Request('GET', '/akun', [], [], []));

        self::assertSame(200, $res->status);
        self::assertStringContainsString('uji@motoguard.test', $res->body);
        self::assertStringContainsString('name="new_password_confirm"', $res->body);
        self::assertStringContainsString('href="/akun" aria-current="page"', $res->body);
        self::assertSame(403, $this->request('POST', '/api/account/password', ['current_password' => self::OLD])->status, 'tanpa CSRF');
    }
}
