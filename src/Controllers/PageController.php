<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class PageController
{
    public function __construct(private App $app) {}

    public function home(Request $req): Response
    {
        return Response::html($this->app->view()->render('pages/home', [
            'title' => 'Peta Live',
            'user' => $req->attrs['user'],
            'csrf' => $this->app->csrf()->token(),
        ]));
    }
}
