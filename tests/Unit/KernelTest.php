<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Http\HttpException;
use MotoGuard\Http\Kernel;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Http\Router;
use PHPUnit\Framework\TestCase;

final class KernelTest extends TestCase
{
    private function kernel(bool $debug = false): Kernel
    {
        $r = new Router();
        $r->get('/boom', static fn(): Response => throw new \RuntimeException('rahasia-internal'));
        $r->get('/api/boom', static fn(): Response => throw new \RuntimeException('rahasia-internal'));
        $r->post('/api/v', static fn(): Response => throw HttpException::validation(['nik' => 'NIK wajib 16 digit']));
        $r->get('/api/x', static fn(): Response => Response::json(['ok' => true]));
        $r->get('/halo', static fn(): Response => Response::html('<p>hai</p>'));

        return new Kernel($r, $debug);
    }

    public function testApi404IsJson(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/api/nope'));
        self::assertSame(404, $res->status);
        self::assertStringStartsWith('application/json', $res->headers['Content-Type']);
        self::assertSame(['error' => ['code' => 'NOT_FOUND', 'message' => 'Halaman/sumber tidak ditemukan']], $res->jsonBody());
    }

    public function testPage404IsHtml(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/tidak-ada'));
        self::assertSame(404, $res->status);
        self::assertStringStartsWith('text/html', $res->headers['Content-Type']);
        self::assertStringContainsString('<h1>Halaman tidak ditemukan</h1>', $res->body);
    }

    public function testApi405(): void
    {
        $res = $this->kernel()->handle(new Request('DELETE', '/api/x'));
        self::assertSame(405, $res->status);
        self::assertSame('GET', $res->headers['Allow']);
        self::assertSame('METHOD_NOT_ALLOWED', $res->jsonBody()['error']['code']);
    }

    public function testApi500HidesDetailsInProd(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/api/boom'));
        self::assertSame(500, $res->status);
        self::assertSame('SERVER_ERROR', $res->jsonBody()['error']['code']);
        self::assertStringNotContainsString('rahasia-internal', $res->body);
    }

    public function testPage500Html(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/boom'));
        self::assertSame(500, $res->status);
        self::assertStringStartsWith('text/html', $res->headers['Content-Type']);
        self::assertStringNotContainsString('rahasia-internal', $res->body);
    }

    public function testValidationHasFields(): void
    {
        $res = $this->kernel()->handle(new Request('POST', '/api/v'));
        self::assertSame(422, $res->status);
        self::assertSame(['nik' => 'NIK wajib 16 digit'], $res->jsonBody()['error']['fields']);
    }

    public function testSecurityHeaders(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/halo'));
        self::assertSame('nosniff', $res->headers['X-Content-Type-Options']);
        self::assertStringContainsString("frame-ancestors 'none'", $res->headers['Content-Security-Policy']);
        self::assertStringContainsString('basemaps.cartocdn.com', $res->headers['Content-Security-Policy']);
        self::assertArrayHasKey('Referrer-Policy', $res->headers);
    }

    public function testCspAllowsLocalOcrOnly(): void
    {
        $res = $this->kernel()->handle(new Request('GET', '/halo'));
        $csp = $res->headers['Content-Security-Policy'];
        self::assertStringContainsString("script-src 'self' 'wasm-unsafe-eval';", $csp);
        self::assertStringContainsString("worker-src 'self' blob:", $csp);
        self::assertStringNotContainsString("'unsafe-eval'", $csp);
        self::assertStringContainsString('camera=(self)', $res->headers['Permissions-Policy']);
    }

    public function testEscapeHelper(): void
    {
        self::assertSame('&lt;script&gt;&quot;x&quot;&apos;', e('<script>"x"\''));
    }
}
