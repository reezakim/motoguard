<?php

declare(strict_types=1);

namespace MotoGuard;

use MotoGuard\Auth\Auth;
use MotoGuard\Controllers\ApiAlertController;
use MotoGuard\Controllers\ApiLiveController;
use MotoGuard\Controllers\ArmadaController;
use MotoGuard\Controllers\AuthController;
use MotoGuard\Controllers\AvailabilityController;
use MotoGuard\Controllers\EngineController;
use MotoGuard\Controllers\HealthController;
use MotoGuard\Controllers\IngestController;
use MotoGuard\Controllers\PageController;
use MotoGuard\Controllers\RekapController;
use MotoGuard\Controllers\RentalController;
use MotoGuard\Controllers\RenterController;
use MotoGuard\Controllers\ReplayController;
use MotoGuard\Http\Csrf;
use MotoGuard\Http\Kernel;
use MotoGuard\Http\Router;
use MotoGuard\Http\Session\PhpSession;
use MotoGuard\Http\Session\SessionStore;
use MotoGuard\Http\View;
use MotoGuard\Support\Clock;
use MotoGuard\Support\Db;
use MotoGuard\Support\Env;
use MotoGuard\Support\SystemClock;
use PDO;

/** Kontainer kecil + daftar rute. Satu instance per request. */
final class App
{
    /** @var \Closure(): PDO */
    private \Closure $dbFactory;
    private ?PDO $pdo = null;
    private SessionStore $session;
    private Clock $clock;
    private ?Auth $auth = null;
    private ?Csrf $csrf = null;

    /** @param (\Closure(): PDO)|null $db */
    public function __construct(?\Closure $db = null, ?SessionStore $session = null, ?Clock $clock = null)
    {
        $this->dbFactory = $db ?? static fn(): PDO => Db::shared();
        $this->session = $session ?? new PhpSession(self::https());
        $this->clock = $clock ?? new SystemClock();
    }

    public static function https(): bool
    {
        return str_starts_with((string) Env::get('APP_URL', ''), 'https://');
    }

    public static function isProd(): bool
    {
        return Env::get('APP_ENV', 'prod') === 'prod';
    }

    /** Kunci HMAC NIK/HP (hex). */
    public function appKey(): string
    {
        return Env::require('APP_KEY');
    }

    public function db(): PDO
    {
        return $this->pdo ??= ($this->dbFactory)();
    }

    public function session(): SessionStore
    {
        return $this->session;
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function auth(): Auth
    {
        return $this->auth ??= new Auth($this->db(), $this->session, $this->clock);
    }

    public function csrf(): Csrf
    {
        return $this->csrf ??= new Csrf($this->session);
    }

    public function view(): View
    {
        return new View(dirname(__DIR__) . '/templates');
    }

    public function kernel(): Kernel
    {
        return new Kernel($this->router(), !self::isProd(), self::https());
    }

    public function router(): Router
    {
        $r = new Router(fn(string $class): object => new $class($this));
        $auth = fn(): \Closure => $this->auth()->middleware();
        $csrf = fn(): \Closure => $this->csrf()->middleware();
        $lazy = static fn(\Closure $make): \Closure => static fn($req, $next) => $make()($req, $next);
        $session = [$lazy($auth)];
        $sessionPost = [$lazy($auth), $lazy($csrf)];

        $r->get('/healthz', [HealthController::class, 'healthz']);
        $r->add('GET|POST', '/ingest/osmand', [IngestController::class, 'osmand']);
        $r->post('/ingest/commands/{id:\d+}/ack', [IngestController::class, 'ack']);
        $r->get('/login', [AuthController::class, 'form']);
        $r->post('/login', [AuthController::class, 'login'], [$lazy($csrf)]);
        $r->post('/logout', [AuthController::class, 'logout'], $sessionPost);

        $r->get('/', [PageController::class, 'home'], $session);
        $r->get('/_ui', [PageController::class, 'ui'], $session);
        $r->get('/api/live', [ApiLiveController::class, 'live'], $session);
        $r->post('/api/alerts/{id:\d+}/ack', [ApiAlertController::class, 'ack'], $sessionPost);
        $r->post('/api/alerts/{id:\d+}/escalate', [ApiAlertController::class, 'escalate'], $sessionPost);
        $r->post('/api/alerts/{id:\d+}/log', [ApiAlertController::class, 'note'], $sessionPost);
        $r->get('/api/alerts', [ApiAlertController::class, 'index'], $session);
        $r->get('/insiden', [ApiAlertController::class, 'page'], $session);

        $r->get('/armada', [ArmadaController::class, 'page'], $session);
        $r->get('/api/units', [ArmadaController::class, 'index'], $session);
        $r->post('/api/units', [ArmadaController::class, 'create'], $sessionPost);
        $r->add('PUT', '/api/units/{id:\d+}', [ArmadaController::class, 'update'], $sessionPost);
        $r->add('DELETE', '/api/units/{id:\d+}', [ArmadaController::class, 'delete'], $sessionPost);
        $r->post('/api/units/{id:\d+}/delete', [ArmadaController::class, 'delete'], $sessionPost);
        $r->post('/api/units/{id:\d+}/engine', [EngineController::class, 'command'], $sessionPost);
        $r->get('/api/commands/{id:\d+}', [EngineController::class, 'show'], $session);
        $r->get('/api/units/{id:\d+}/track', [ReplayController::class, 'track'], $session);
        $r->get('/replay', [ReplayController::class, 'page'], $session);
        $r->get('/penyewa', [RenterController::class, 'page'], $session);
        $r->get('/sewa', [RentalController::class, 'page'], $session);
        $r->get('/api/rentals', [RentalController::class, 'index'], $session);
        $r->post('/api/rentals', [RentalController::class, 'create'], $sessionPost);
        $r->post('/api/rentals/{id:\d+}/activate', [RentalController::class, 'activate'], $sessionPost);
        $r->post('/api/rentals/{id:\d+}/cancel', [RentalController::class, 'cancel'], $sessionPost);
        $r->get('/api/rentals/{id:\d+}/return-preview', [RentalController::class, 'returnPreview'], $session);
        $r->post('/api/rentals/{id:\d+}/return', [RentalController::class, 'return'], $sessionPost);
        $r->get('/ketersediaan', [AvailabilityController::class, 'page'], $session);
        $r->get('/rekap', [RekapController::class, 'page'], $session);
        $r->get('/api/rekap', [RekapController::class, 'api'], $session);
        $r->get('/api/availability', [AvailabilityController::class, 'api'], $session);
        $r->post('/api/renters/check', [RenterController::class, 'check'], $sessionPost);
        $r->post('/api/renters', [RenterController::class, 'create'], $sessionPost);
        $r->post('/api/renters/{id:\d+}/approve', [RenterController::class, 'approve'], $sessionPost);
        $r->post('/api/renters/{id:\d+}/blacklist', [RenterController::class, 'blacklist'], $sessionPost);

        return $r;
    }
}
