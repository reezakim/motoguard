<?php

declare(strict_types=1);

use MotoGuard\App;
use MotoGuard\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

$req = Request::fromGlobals();
(new App())->kernel()->handle($req)->send($req->method !== 'HEAD');
