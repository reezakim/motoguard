<?php

declare(strict_types=1);

namespace MotoGuard\Http;

use MotoGuard\Support\Log;

/** Menjalankan router, menerjemahkan exception ke respons, dan memasang header keamanan. */
final class Kernel
{
    public function __construct(
        private Router $router,
        private bool $debug = false,
        private bool $https = false,
    ) {}

    public function handle(Request $req): Response
    {
        try {
            $res = $this->router->dispatch($req);
        } catch (HttpException $e) {
            $res = $this->renderError($req, $e->status, $e->errorCode, $e->getMessage(), $e->fields);
            foreach ($e->headers as $k => $v) {
                $res->withHeader($k, $v);
            }
        } catch (\Throwable $e) {
            Log::error('unhandled', [
                'path' => $req->path,
                'ex' => $e::class,
                'message' => $e->getMessage(),
                'at' => $e->getFile() . ':' . $e->getLine(),
            ]);
            $msg = $this->debug ? $e::class . ': ' . $e->getMessage() : 'Terjadi kesalahan pada server';
            $res = $this->renderError($req, 500, 'SERVER_ERROR', $msg);
        }

        return $this->secure($res);
    }

    /** @param array<string, string> $fields */
    public function renderError(Request $req, int $status, string $code, string $message, array $fields = []): Response
    {
        if ($req->wantsJson()) {
            $err = ['code' => $code, 'message' => $message];
            if ($fields !== []) {
                $err['fields'] = $fields;
            }

            return Response::json(['error' => $err], $status);
        }
        $title = e($status . ' · ' . $message);
        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . $title . ' — MotoGuard</title></head><body>'
            . '<main><h1>' . e((string) $status) . '</h1><p>' . e($message) . '</p>'
            . '<p><a href="/">Kembali ke Peta Live</a></p></main></body></html>';

        return Response::html($html, $status);
    }

    public const DEFAULT_TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

    /** URL tile peta (env MAP_TILE_URL, mis. CARTO dengan api_key); default OSM standar. */
    public static function tileUrl(): string
    {
        return \MotoGuard\Support\Env::get('MAP_TILE_URL', self::DEFAULT_TILE_URL) ?? self::DEFAULT_TILE_URL;
    }

    public static function csp(): string
    {
        $host = (string) parse_url(str_replace(['{s}', '{z}', '{x}', '{y}', '{r}'], ['a', '0', '0', '0', ''], self::tileUrl()), PHP_URL_HOST);
        $tiles = 'https://*.basemaps.cartocdn.com https://tile.openstreetmap.org'
            . ($host !== '' ? ' https://' . preg_replace('/^[a-z]\./', '*.', $host) . ' https://' . $host : '');

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data: {$tiles}",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    private function secure(Response $res): Response
    {
        $res->withHeader('Content-Security-Policy', self::csp())
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->withHeader('Cross-Origin-Opener-Policy', 'same-origin');
        if ($this->https) {
            $res->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }
        if (!isset($res->headers['Cache-Control'])) {
            $res->withHeader('Cache-Control', 'no-store');
        }

        return $res;
    }
}
