<?php

declare(strict_types=1);

namespace MotoGuard;

use MotoGuard\Controllers\HealthController;
use MotoGuard\Http\Kernel;
use MotoGuard\Http\Router;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use PDO;

/** Merakit router + dependensi. Satu tempat daftar rute. */
final class App
{
    /** @var \Closure(): PDO */
    private \Closure $db;

    /** @param (\Closure(): PDO)|null $db */
    public function __construct(?\Closure $db = null)
    {
        $this->db = $db ?? static fn(): PDO => Db::shared();
    }

    public function kernel(): Kernel
    {
        return new Kernel(
            $this->router(),
            Env::get('APP_ENV', 'prod') !== 'prod',
            str_starts_with((string) Env::get('APP_URL', ''), 'https://'),
        );
    }

    public function router(): Router
    {
        $db = $this->db;
        $r = new Router(static fn(string $class): object => new $class($db));

        $r->get('/healthz', [HealthController::class, 'healthz']);

        return $r;
    }
}
