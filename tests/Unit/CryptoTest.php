<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Security\Crypto;
use MotoGuard\Security\CryptoException;
use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testEncryptDecryptRoundTrip(): void
    {
        $key = random_bytes(32);
        $aad = 'renter_location:42:home';
        $payload = ['lat' => -6.8915, 'lng' => 107.617, 'address' => ['street' => 'Jl. Contoh No. 10']];

        $enc = Crypto::encryptJson($payload, $key, $aad);
        self::assertNotSame($enc['ciphertext'], json_encode($payload));
        self::assertSame(12, strlen($enc['nonce']));
        self::assertSame(16, strlen($enc['tag']));

        $dec = Crypto::decryptJson($enc['ciphertext'], $enc['nonce'], $enc['tag'], $key, $aad);
        self::assertSame($payload, $dec);
    }

    public function testWrongKeyFailsClosed(): void
    {
        $enc = Crypto::encrypt('rahasia', random_bytes(32), 'ctx:1');
        $this->expectException(CryptoException::class);
        Crypto::decrypt($enc['ciphertext'], $enc['nonce'], $enc['tag'], random_bytes(32), 'ctx:1');
    }

    public function testWrongAadFailsClosed(): void
    {
        $key = random_bytes(32);
        $enc = Crypto::encrypt('rahasia', $key, 'renter_location:1:home');
        $this->expectException(CryptoException::class);
        Crypto::decrypt($enc['ciphertext'], $enc['nonce'], $enc['tag'], $key, 'renter_location:2:home');
    }

    public function testTamperedCiphertextOrTagFailsClosed(): void
    {
        $key = random_bytes(32);
        $enc = Crypto::encrypt('rahasia', $key, 'ctx:1');
        $tampered = $enc['ciphertext'];
        $tampered[0] = chr(ord($tampered[0]) ^ 0xFF);
        $this->expectException(CryptoException::class);
        Crypto::decrypt($tampered, $enc['nonce'], $enc['tag'], $key, 'ctx:1');
    }

    public function testMissingEnvKeyFailsClosed(): void
    {
        putenv('NON_EXISTENT_CRYPTO_KEY_TEST');
        $this->expectException(CryptoException::class);
        Crypto::keyFromEnv('NON_EXISTENT_CRYPTO_KEY_TEST');
    }
}
