<?php

declare(strict_types=1);

namespace MotoGuard\Http;

use MotoGuard\Http\Session\SessionStore;

/** Token CSRF per sesi: form `_csrf` atau header `X-CSRF-Token`. */
final class Csrf
{
    private const KEY = '_csrf';

    public function __construct(private SessionStore $session) {}

    public function token(): string
    {
        $t = $this->session->get(self::KEY);
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            $this->session->set(self::KEY, $t);
        }

        return $t;
    }

    public function valid(Request $req): bool
    {
        $given = $req->header('x-csrf-token') ?? (is_string($req->body['_csrf'] ?? null) ? $req->body['_csrf'] : '');
        $expected = $this->session->get(self::KEY);

        return is_string($expected) && $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }

    /** Middleware: tolak metode non-aman tanpa token valid (403). */
    public function middleware(): \Closure
    {
        return function (Request $req, callable $next): Response {
            if (!in_array($req->method, ['GET', 'HEAD', 'OPTIONS'], true) && !$this->valid($req)) {
                throw HttpException::forbidden('Token CSRF tidak valid. Muat ulang halaman lalu coba lagi.');
            }

            return $next($req);
        };
    }
}
