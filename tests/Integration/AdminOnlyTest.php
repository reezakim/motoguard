<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Integration;

/** S6: aplikasi khusus admin rental. Portal penyewa tidak ada. */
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
}
