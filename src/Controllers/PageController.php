<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Page;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;

final class PageController
{
    public function __construct(private App $app) {}

    public function home(Request $req): Response
    {
        return (new Page($this->app))->render($req, 'pages/home', 'Peta Live', 'peta');
    }

    /** /_ui — etalase komponen, hanya dev. */
    public function ui(Request $req): Response
    {
        if (App::isProd()) {
            throw HttpException::notFound();
        }

        return (new Page($this->app))->render($req, 'pages/ui', 'Komponen UI', '');
    }
}
