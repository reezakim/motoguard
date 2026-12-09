<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;

final class AuthTest extends DbTestCase
{
    private const PASS = 'sandi-uji-panjang';

    protected function setUp(): void
    {
        parent::setUp();
        self::pdo()->prepare('INSERT INTO users (email, name, password_hash, role) VALUES (?, ?, ?, ?)')
            ->execute(['petugas@motoguard.test', 'Asep Petugas', Auth::hash(self::PASS), 'petugas']);
    }

    private function csrf(): string
    {
        return $this->app()->csrf()->token();
    }

    /** @return array<string, string> */
    private function form(string $password, string $email = 'petugas@motoguard.test'): array
    {
        return ['email' => $email, 'password' => $password, '_csrf' => $this->csrf()];
    }

    public function testLoginPageRenders(): void
    {
        $res = $this->request('GET', '/login');
        self::assertSame(200, $res->status);
        self::assertStringContainsString('name="_csrf"', $res->body);
    }

    public function testHomeRedirectsToLoginWhenAnonymous(): void
    {
        $res = $this->request('GET', '/');
        self::assertSame(303, $res->status);
        self::assertSame('/login', $res->headers['Location']);
    }

    public function testLoginSuccessRegeneratesSessionAndOpensHome(): void
    {
        $before = $this->session->id();
        $res = $this->request('POST', '/login', $this->form(self::PASS));
        self::assertSame(303, $res->status);
        self::assertSame('/', $res->headers['Location']);
        self::assertNotSame($before, $this->session->id());
        self::assertIsInt($this->session->get('user_id'));

        $home = $this->request('GET', '/');
        self::assertSame(200, $home->status);
        self::assertStringContainsString('Asep Petugas', $home->body);
    }

    public function testLoginWrongPassword(): void
    {
        $res = $this->request('POST', '/login', $this->form('salah-total'));
        self::assertSame(422, $res->status);
        self::assertStringContainsString('Email atau kata sandi salah', $res->body);
        self::assertNull($this->session->get('user_id'));
    }

    public function testLockedAfterFiveFailures(): void
    {
        for ($i = 0; $i < Auth::MAX_FAILS; ++$i) {
            self::assertSame(422, $this->request('POST', '/login', $this->form('salah-' . $i))->status);
        }
        $res = $this->request('POST', '/login', $this->form(self::PASS));
        self::assertSame(429, $res->status);
        self::assertArrayHasKey('Retry-After', $res->headers);
        self::assertNull($this->session->get('user_id'));

        // Setelah jendela 15 menit lewat, boleh lagi.
        $this->clock->advance('+16 minutes');
        self::assertSame(303, $this->request('POST', '/login', $this->form(self::PASS))->status);
    }

    public function testLockIsPerIpToo(): void
    {
        for ($i = 0; $i < Auth::MAX_FAILS; ++$i) {
            $this->request('POST', '/login', $this->form('x', "acak{$i}@contoh.test"), [], '10.9.9.9');
        }
        self::assertSame(429, $this->request('POST', '/login', $this->form(self::PASS), [], '10.9.9.9')->status);
        self::assertSame(303, $this->request('POST', '/login', $this->form(self::PASS), [], '10.0.0.2')->status);
    }

    public function testPostWithoutCsrfIs403(): void
    {
        $res = $this->request('POST', '/login', ['email' => 'petugas@motoguard.test', 'password' => self::PASS]);
        self::assertSame(403, $res->status);
        self::assertNull($this->session->get('user_id'));
    }

    public function testLogoutRequiresCsrf(): void
    {
        $this->request('POST', '/login', $this->form(self::PASS));
        self::assertSame(403, $this->request('POST', '/logout')->status);
        self::assertSame(403, $this->request('POST', '/logout', [], ['accept' => 'application/json'])->status);
        $ok = $this->request('POST', '/logout', ['_csrf' => $this->csrf()]);
        self::assertSame(303, $ok->status);
        self::assertSame(303, $this->request('GET', '/')->status);
    }

    public function testCsrfHeaderAccepted(): void
    {
        $res = $this->request('POST', '/login', ['email' => 'petugas@motoguard.test', 'password' => self::PASS], [
            'x-csrf-token' => $this->csrf(),
            'accept' => 'application/json',
        ]);
        self::assertSame(200, $res->status);
        self::assertTrue($res->jsonBody()['ok']);
    }
}
