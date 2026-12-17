<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

use MotoGuard\Auth\Auth;

/** S6: aplikasi khusus admin rental. Portal penyewa tidak ada, peran `penyewa` tidak bisa masuk. */
final class AdminOnlyTest extends DbTestCase
{
    public function testCustomerPortalRoutesAreGone(): void
    {
        $this->login('admin');
        foreach (['/register', '/customer', '/customer/profil', '/customer/katalog', '/customer/riwayat'] as $path) {
            self::assertSame(404, $this->request('GET', $path)->status, "GET {$path}");
        }
        foreach (['/api/customer/profile', '/api/customer/units', '/api/customer/documents', '/api/customer/locations'] as $path) {
            self::assertSame(404, $this->api('GET', $path)[0], "GET {$path}");
        }
        self::assertSame(404, $this->api('POST', '/api/customer/register', ['email' => 'x@motoguard.test'])[0]);
    }

    public function testLoginPageDoesNotOfferRegistration(): void
    {
        self::assertStringNotContainsString('/register', $this->request('GET', '/login')->body);
    }

    public function testRenterAccountCannotLogInAndOldSessionIsDropped(): void
    {
        $db = self::pdo();
        $db->prepare("INSERT INTO users (email, name, password_hash, role) VALUES ('p@motoguard.test', 'Akun Lama', ?, 'penyewa')")
            ->execute([Auth::hash('sandi-penyewa-kuat')]);
        $id = (int) $db->lastInsertId();

        [$status, $body] = $this->api('POST', '/login', ['email' => 'p@motoguard.test', 'password' => 'sandi-penyewa-kuat']);
        self::assertSame(422, $status);
        self::assertSame('Email atau kata sandi salah.', $body['error']['message']);
        self::assertNull($this->session->get('user_id'));

        $this->session->set('user_id', $id);
        self::assertSame(401, $this->api('GET', '/api/units')[0]);
        self::assertSame(303, $this->request('GET', '/')->status);
    }
}
