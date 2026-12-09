<?php

declare(strict_types=1);

namespace MotoGuard\Tests\Unit;

use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $r = new Router();
        $r->get('/', static fn(): Response => Response::text('home'));
        $r->get('/api/units/{id:\d+}', static fn(Request $q): Response => Response::text('unit ' . $q->param('id')));
        $r->add('PUT|DELETE', '/api/units/{id:\d+}', static fn(Request $q): Response => Response::text($q->method));
        $r->get('/api/units/{id}/track', static fn(Request $q): Response => Response::text('track ' . $q->param('id')));

        return $r;
    }

    public function testStaticRoute(): void
    {
        self::assertSame('home', $this->router()->dispatch(new Request('GET', '/'))->body);
    }

    public function testParamWithRegex(): void
    {
        $r = $this->router();
        self::assertSame('unit 42', $r->dispatch(new Request('GET', '/api/units/42'))->body);
        self::assertSame('track abc', $r->dispatch(new Request('GET', '/api/units/abc/track'))->body);
        self::assertSame('DELETE', $r->dispatch(new Request('DELETE', '/api/units/42'))->body);
    }

    public function testRegexMismatchIs404(): void
    {
        $this->expectExceptionObject(HttpException::notFound());
        $this->router()->dispatch(new Request('GET', '/api/units/abc'));
    }

    public function testUnknownPathIs404(): void
    {
        try {
            $this->router()->dispatch(new Request('GET', '/nope'));
            self::fail('harus 404');
        } catch (HttpException $e) {
            self::assertSame(404, $e->status);
        }
    }

    public function testWrongMethodIs405WithAllow(): void
    {
        try {
            $this->router()->dispatch(new Request('POST', '/api/units/1'));
            self::fail('harus 405');
        } catch (HttpException $e) {
            self::assertSame(405, $e->status);
            self::assertSame('GET, PUT, DELETE', $e->headers['Allow']);
        }
    }

    public function testHeadServedByGet(): void
    {
        self::assertSame('home', $this->router()->dispatch(new Request('HEAD', '/'))->body);
    }

    public function testMiddlewareOrder(): void
    {
        $log = [];
        $mw = static function (string $name) use (&$log): callable {
            return static function (Request $r, callable $next) use ($name, &$log): Response {
                $log[] = $name;

                return $next($r);
            };
        };
        $r = new Router();
        $r->get('/x', static fn(): Response => Response::text('ok'), [$mw('a'), $mw('b')]);
        self::assertSame('ok', $r->dispatch(new Request('GET', '/x'))->body);
        self::assertSame(['a', 'b'], $log);
    }

    public function testClassHandlerResolvedViaResolver(): void
    {
        $r = new Router(static fn(string $c): object => new $c('dari-resolver'));
        $r->get('/c', [StubController::class, 'show']);
        self::assertSame('dari-resolver', $r->dispatch(new Request('GET', '/c'))->body);
    }
}

final class StubController
{
    public function __construct(private string $v) {}

    public function show(): Response
    {
        return Response::text($this->v);
    }
}
