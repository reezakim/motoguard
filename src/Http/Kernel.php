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
        } catch (\PDOException $e) {
            Log::error('db_error', ['path' => $req->path, 'code' => $e->getCode(), 'message' => $e->getMessage()]);
            if (self::isDbDown($e)) {
                $res = $this->renderError($req, 503, 'DB_UNAVAILABLE', 'Database tidak bisa dihubungi. Data tidak hilang; muat ulang halaman ini dalam beberapa detik.', [], 'Petugas teknis: periksa layanan db dengan docker compose ps lalu docker compose logs db.');
                $res->withHeader('Retry-After', '10');
            } else {
                $res = $this->renderError($req, 500, 'SERVER_ERROR', $this->debug ? 'PDOException: ' . $e->getMessage() : 'Terjadi kesalahan pada server');
            }
        } catch (\MotoGuard\Security\CryptoException $e) {
            Log::error('crypto_error', ['path' => $req->path, 'message' => $e->getMessage()]);
            $res = $this->renderError($req, 503, 'CRYPTO_UNAVAILABLE', 'Layanan perlindungan data tidak tersedia. Operasi dibatalkan demi keamanan.');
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

        return $this->secure($res, $req);
    }

    /** Koneksi DB gagal / terputus (bukan kesalahan SQL). */
    public static function isDbDown(\PDOException $e): bool
    {
        return (bool) preg_match('/\[(2002|2003|2005|2006|2013|1045|1049|1040|1053)\]|server has gone away|Server shutdown|Connection refused|getaddrinfo/i', $e->getMessage())
            || in_array((int) $e->getCode(), [2002, 2003, 2005, 2006, 2013, 1045, 1049, 1040, 1053], true);
    }

    /** @param array<string, string> $fields */
    public function renderError(Request $req, int $status, string $code, string $message, array $fields = [], string $hint = ''): Response
    {
        if ($req->wantsJson()) {
            $err = ['code' => $code, 'message' => $message];
            if ($fields !== []) {
                $err['fields'] = $fields;
            }

            return Response::json(['error' => $err], $status);
        }
        $heads = [400 => 'Permintaan tidak valid', 401 => 'Perlu masuk', 403 => 'Akses ditolak', 404 => 'Halaman tidak ditemukan',
            405 => 'Metode tidak diizinkan', 409 => 'Bentrok data', 419 => 'Sesi kedaluwarsa', 422 => 'Data belum benar',
            429 => 'Terlalu banyak percobaan', 503 => 'Layanan sedang tidak tersedia'];
        $head = $heads[$status] ?? 'Terjadi kesalahan';
        $html = '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>' . e($head) . ' · MotoGuard</title>'
            . implode('', array_map(
                static fn(string $name): string => '<link rel="stylesheet" href="' . asset("/assets/css/{$name}.css") . '">',
                ['tokens', 'fonts', 'base', 'app'],
            ))
            . '</head>'
            . '<body class="is-bare"><main class="error-box panel" id="main">'
            . '<p class="mono muted">MotoGuard · ' . e((string) $status) . '</p>'
            . '<h1>' . e($head) . '</h1><p>' . e($message) . '</p>'
            . ($hint !== '' ? '<p class="muted">' . e($hint) . '</p>' : '')
            . '<p class="btn-row">' . ($status >= 500 ? '<a class="btn btn--primary" href="' . e($req->path) . '">Muat ulang</a>' : '')
            . '<a class="btn' . ($status >= 500 ? '' : ' btn--primary') . '" href="/">Kembali ke Beranda</a></p></main></body></html>';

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
        $sources = ['https://*.basemaps.cartocdn.com', 'https://tile.openstreetmap.org'];
        if ($host !== '') {
            array_push($sources, 'https://' . preg_replace('/^[a-z]\./', '*.', $host), 'https://' . $host);
        }
        $tiles = implode(' ', array_values(array_unique($sources)));

        return implode('; ', [
            "default-src 'self'",
            // 'wasm-unsafe-eval' + worker blob: hanya untuk OCR KTP (Tesseract.js) di browser.
            "script-src 'self' 'wasm-unsafe-eval'",
            "worker-src 'self' blob:",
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

    private function secure(Response $res, Request $req): Response
    {
        $res->withHeader('Content-Security-Policy', self::csp())
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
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
