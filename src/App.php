<?php

declare(strict_types=1);

namespace MotoGuard;

use MotoGuard\Auth\Auth;
use MotoGuard\Controllers\AdminDocumentController;
use MotoGuard\Controllers\AdminLocationController;
use MotoGuard\Controllers\ApiAlertController;
use MotoGuard\Controllers\ApiLiveController;
use MotoGuard\Controllers\ArmadaController;
use MotoGuard\Controllers\AuthController;
use MotoGuard\Controllers\AvailabilityController;
use MotoGuard\Controllers\CustomerAuthController;
use MotoGuard\Controllers\CustomerDocumentController;
use MotoGuard\Controllers\CustomerLocationController;
use MotoGuard\Controllers\CustomerPortalController;
use MotoGuard\Controllers\DemoController;
use MotoGuard\Controllers\EngineController;
use MotoGuard\Controllers\HealthController;
use MotoGuard\Controllers\IngestController;
use MotoGuard\Controllers\MfaController;
use MotoGuard\Controllers\PageController;
use MotoGuard\Controllers\RentalController;
use MotoGuard\Controllers\RenterController;
use MotoGuard\Controllers\ReplayController;
use MotoGuard\Http\Csrf;
use MotoGuard\Http\Kernel;
use MotoGuard\Http\Router;
use MotoGuard\Http\Session\PhpSession;
use MotoGuard\Http\Session\SessionStore;
use MotoGuard\Http\View;
use MotoGuard\Repo\AuditRepo;
use MotoGuard\Repo\RenterPrivateDataRepo;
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

    /**
     * Endpoint telematics/GPS legacy (ingest, live, replay, engine command)
     * SELALU MATI di production; hanya bisa diaktifkan eksplisit di dev/demo.
     */
    public static function legacyTelemetryEnabled(): bool
    {
        return !self::isProd() && Env::bool('LEGACY_GPS_DEMO');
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

    public function audit(): AuditRepo
    {
        return new AuditRepo($this->db(), $this->clock);
    }

    public function privateData(): RenterPrivateDataRepo
    {
        return new RenterPrivateDataRepo($this->db(), $this->clock, $this->appKey());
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
        $staff = fn(): \Closure => $this->auth()->requireRoles(['admin', 'petugas']);
        $adminOnly = fn(): \Closure => $this->auth()->requireRoles(['admin']);
        $locationPerm = fn(): \Closure => $this->auth()->requireRoles(['admin', 'petugas'], 'view_precise_location');
        $docPerm = fn(): \Closure => $this->auth()->requireRoles(['admin', 'petugas'], 'view_documents');
        $blacklistPerm = fn(): \Closure => $this->auth()->requireRoles(['admin', 'petugas'], 'manage_blacklist');
        $reauth = fn(): \Closure => $this->auth()->requireRecentReauth();
        $customer = fn(): \Closure => $this->auth()->requireCustomer();
        $csrf = fn(): \Closure => $this->csrf()->middleware();
        $lazy = static fn(\Closure $make): \Closure => static fn($req, $next) => $make()($req, $next);

        $anyAuthPost = [$lazy($auth), $lazy($csrf)];
        $staffGet = [$lazy($staff)];
        $staffPost = [$lazy($staff), $lazy($csrf)];
        $staffReauthPost = [$lazy($staff), $lazy($csrf), $lazy($reauth)];
        $adminPost = [$lazy($adminOnly), $lazy($csrf)];
        $locGet = [$lazy($locationPerm)];
        $locPost = [$lazy($locationPerm), $lazy($csrf)];
        $docGet = [$lazy($docPerm)];
        $docContentGet = [$lazy($docPerm), $lazy($reauth)];
        $docPost = [$lazy($docPerm), $lazy($csrf)];
        $blacklistPost = [$lazy($blacklistPerm), $lazy($csrf), $lazy($reauth)];
        $custGet = [$lazy($customer)];
        $custPost = [$lazy($customer), $lazy($csrf)];

        $r->get('/healthz', [HealthController::class, 'healthz']);
        if (self::legacyTelemetryEnabled()) {
            $r->add('GET|POST', '/ingest/osmand', [IngestController::class, 'osmand']);
            $r->post('/ingest/commands/{id:\d+}/ack', [IngestController::class, 'ack']);
        }

        // Auth, MFA, re-auth & registrasi publik
        $r->get('/login', [AuthController::class, 'form']);
        $r->post('/login', [AuthController::class, 'login'], [$lazy($csrf)]);
        $r->get('/mfa/verify', [MfaController::class, 'verifyPage']);
        $r->post('/mfa/verify', [MfaController::class, 'verifyLogin'], [$lazy($csrf)]);
        $r->post('/api/auth/mfa-verify', [MfaController::class, 'verifyLogin'], [$lazy($csrf)]);
        $r->post('/api/auth/reauth', [MfaController::class, 'reauth'], $anyAuthPost);
        $r->post('/logout', [AuthController::class, 'logout'], $anyAuthPost);
        $r->get('/register', [CustomerAuthController::class, 'registerForm']);
        $r->post('/register', [CustomerAuthController::class, 'register'], [$lazy($csrf)]);
        $r->post('/api/customer/register', [CustomerAuthController::class, 'register'], [$lazy($csrf)]);

        // Portal penyewa (wajib role penyewa + ownership via users.renter_id)
        $r->get('/customer', [CustomerPortalController::class, 'dashboard'], $custGet);
        $r->get('/customer/profil', [CustomerPortalController::class, 'profilePage'], $custGet);
        $r->get('/customer/katalog', [CustomerPortalController::class, 'catalogPage'], $custGet);
        $r->get('/customer/riwayat', [CustomerPortalController::class, 'historyPage'], $custGet);
        $r->get('/api/customer/profile', [CustomerPortalController::class, 'profile'], $custGet);
        $r->add('PATCH|POST', '/api/customer/profile', [CustomerPortalController::class, 'updateProfile'], $custPost);
        $r->get('/api/customer/units', [CustomerPortalController::class, 'catalogApi'], $custGet);
        $r->get('/api/customer/rentals', [CustomerPortalController::class, 'rentals'], $custGet);
        $r->post('/api/customer/rental-requests', [CustomerPortalController::class, 'createRentalRequest'], $custPost);
        $r->post('/api/customer/rentals/{id:\d+}/cancel', [CustomerPortalController::class, 'cancelRentalRequest'], $custPost);
        $r->get('/api/customer/locations', [CustomerLocationController::class, 'show'], $custGet);
        $r->post('/api/customer/locations/registration', [CustomerLocationController::class, 'saveRegistration'], $custPost);
        $r->post('/api/customer/locations/home', [CustomerLocationController::class, 'saveHome'], $custPost);
        $r->get('/api/customer/documents', [CustomerDocumentController::class, 'index'], $custGet);
        $r->get('/api/customer/documents/{id:\d+}', [CustomerDocumentController::class, 'show'], $custGet);
        $r->post('/api/customer/documents', [CustomerDocumentController::class, 'upload'], $custPost);

        // Dashboard & API admin/petugas (menolak role penyewa)
        $r->get('/', [PageController::class, 'home'], $staffGet);
        $r->get('/admin', [PageController::class, 'home'], $staffGet);
        $r->get('/lokasi', [AdminLocationController::class, 'page'], $locGet);
        $r->get('/admin/lokasi', [AdminLocationController::class, 'page'], $locGet);
        $r->get('/api/admin/locations', [AdminLocationController::class, 'index'], $locGet);
        $r->add('PATCH|POST', '/api/admin/renters/{id:\d+}/home-location', [AdminLocationController::class, 'updateHomeLocation'], $locPost);
        $r->post('/api/admin/branch-location', [AdminLocationController::class, 'updateBranch'], $adminPost);
        $r->get('/api/admin/renters/{id:\d+}/documents', [AdminDocumentController::class, 'listForRenter'], $docGet);
        $r->get('/api/admin/documents/{id:\d+}/content', [AdminDocumentController::class, 'content'], $docContentGet);
        $r->post('/api/admin/documents/{id:\d+}/review', [AdminDocumentController::class, 'review'], $docPost);
        $r->post('/api/admin/mfa/setup', [MfaController::class, 'setup'], $staffPost);
        $r->post('/api/admin/mfa/confirm', [MfaController::class, 'confirm'], $staffPost);
        $r->post('/api/admin/mfa/disable', [MfaController::class, 'disable'], $staffReauthPost);
        $r->get('/_ui', [PageController::class, 'ui'], $staffGet);
        $r->get('/tentang', [PageController::class, 'about'], $staffGet);
        $r->post('/api/alerts', [ApiAlertController::class, 'create'], $staffPost);
        $r->post('/api/alerts/{id:\d+}/ack', [ApiAlertController::class, 'ack'], $staffPost);
        $r->post('/api/alerts/{id:\d+}/escalate', [ApiAlertController::class, 'escalate'], $staffPost);
        $r->post('/api/alerts/{id:\d+}/log', [ApiAlertController::class, 'note'], $staffPost);
        $r->get('/api/alerts', [ApiAlertController::class, 'index'], $staffGet);
        $r->get('/insiden', [ApiAlertController::class, 'page'], $staffGet);

        $r->get('/armada', [ArmadaController::class, 'page'], $staffGet);
        $r->get('/api/units', [ArmadaController::class, 'index'], $staffGet);
        $r->post('/api/units', [ArmadaController::class, 'create'], $staffPost);
        $r->add('PUT', '/api/units/{id:\d+}', [ArmadaController::class, 'update'], $staffPost);
        $r->add('DELETE', '/api/units/{id:\d+}', [ArmadaController::class, 'delete'], $staffPost);
        $r->post('/api/units/{id:\d+}/delete', [ArmadaController::class, 'delete'], $staffPost);
        if (self::legacyTelemetryEnabled()) {
            $r->get('/api/live', [ApiLiveController::class, 'live'], $staffGet);
            $r->post('/api/units/{id:\d+}/engine', [EngineController::class, 'command'], $staffPost);
            $r->get('/api/commands/{id:\d+}', [EngineController::class, 'show'], $staffGet);
            $r->get('/api/units/{id:\d+}/track', [ReplayController::class, 'track'], $staffGet);
            $r->get('/replay', [ReplayController::class, 'page'], $staffGet);
        }
        $r->get('/penyewa', [RenterController::class, 'page'], $staffGet);
        $r->get('/sewa', [RentalController::class, 'page'], $staffGet);
        $r->get('/api/rentals', [RentalController::class, 'index'], $staffGet);
        $r->post('/api/rentals', [RentalController::class, 'create'], $staffPost);
        $r->post('/api/rentals/{id:\d+}/activate', [RentalController::class, 'activate'], $staffPost);
        $r->post('/api/rentals/{id:\d+}/cancel', [RentalController::class, 'cancel'], $staffPost);
        $r->get('/api/rentals/{id:\d+}/return-preview', [RentalController::class, 'returnPreview'], $staffGet);
        $r->post('/api/rentals/{id:\d+}/return', [RentalController::class, 'return'], $staffPost);
        $r->get('/ketersediaan', [AvailabilityController::class, 'page'], $staffGet);
        if (!self::isProd() && \MotoGuard\Http\Page::demoMode()) {
            $r->get('/demo', [DemoController::class, 'page'], $staffGet);
            $r->get('/api/demo/status', [DemoController::class, 'status'], $staffGet);
            $r->post('/api/demo/scenario', [DemoController::class, 'scenario'], $staffPost);
        }
        $r->get('/api/availability', [AvailabilityController::class, 'api'], $staffGet);
        $r->post('/api/renters/check', [RenterController::class, 'check'], $staffPost);
        $r->post('/api/renters', [RenterController::class, 'create'], $staffPost);
        $r->post('/api/renters/{id:\d+}/approve', [RenterController::class, 'approve'], $staffPost);
        $r->post('/api/renters/{id:\d+}/verify', [RenterController::class, 'verify'], $staffPost);
        $r->post('/api/renters/{id:\d+}/blacklist', [RenterController::class, 'blacklist'], $blacklistPost);
        $r->get('/api/admin/renters', [RenterController::class, 'indexApi'], $staffGet);
        $r->get('/api/admin/renters/{id:\d+}', [RenterController::class, 'showApi'], $staffGet);
        $r->post('/api/admin/renters/{id:\d+}/verify', [RenterController::class, 'verify'], $staffPost);

        return $r;
    }
}
