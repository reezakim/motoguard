<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

MotoGuard\Support\Log::$muted = true;

// Kunci HMAC tetap untuk test (tidak memakai APP_KEY lingkungan).
putenv('APP_KEY=' . str_repeat('ab', 32));
