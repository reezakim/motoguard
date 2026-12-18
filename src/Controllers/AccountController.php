<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Auth\Auth;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Security\MfaService;

/** /akun — profil singkat dan ganti kata sandi akun yang sedang masuk. */
final class AccountController
{
    public function __construct(private App $app) {}

    public function page(Request $req): Response
    {
        $user = $this->app->auth()->user() ?? [];

        return (new Page($this->app))->render($req, 'pages/akun', 'Akun', 'akun', [
            'account' => $user,
            'mfa' => (new MfaService($this->app->db(), $this->app->clock()))->isEnabled((int) ($user['id'] ?? 0)),
            'changed' => isset($req->query['diganti']),
            'minLength' => Auth::MIN_PASSWORD,
            'scripts' => [],
        ]);
    }

    /** POST /api/account/password */
    public function password(Request $req): Response
    {
        $this->app->auth()->changePassword(
            (string) ($req->body['current_password'] ?? ''),
            (string) ($req->body['new_password'] ?? ''),
            (string) ($req->body['new_password_confirm'] ?? ''),
            $req->ip,
        );

        return Response::json(['ok' => true]);
    }
}
