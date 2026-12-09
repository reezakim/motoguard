<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Support\Log;

final class AuthController
{
    public function __construct(private App $app) {}

    public function form(Request $req): Response
    {
        if ($this->app->auth()->user() !== null) {
            return Response::redirect('/');
        }

        return $this->page();
    }

    public function login(Request $req): Response
    {
        $email = $req->str('email');
        try {
            $user = $this->app->auth()->attempt($email, (string) ($req->body['password'] ?? ''), $req->ip);
        } catch (HttpException $e) {
            Log::warn('login_failed', ['ip' => $req->ip, 'status' => $e->status]);
            if ($req->wantsJson()) {
                throw $e;
            }
            $res = $this->page($e->getMessage(), $email, $e->status);
            foreach ($e->headers as $k => $v) {
                $res->withHeader($k, $v);
            }

            return $res;
        }
        Log::info('login', ['user_id' => $user['id'], 'ip' => $req->ip]);

        return $req->wantsJson()
            ? Response::json(['ok' => true, 'csrf' => $this->app->csrf()->token()])
            : Response::redirect('/');
    }

    public function logout(Request $req): Response
    {
        $this->app->auth()->logout();

        return Response::redirect('/login');
    }

    private function page(?string $error = null, string $email = '', int $status = 200): Response
    {
        return Response::html($this->app->view()->render('pages/login', [
            'title' => 'Masuk',
            'csrf' => $this->app->csrf()->token(),
            'error' => $error,
            'email' => $email,
            'bare' => true,
        ]), $status);
    }
}
