<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

MotoGuard\Support\Log::$muted = true;

// Kunci HMAC & enkripsi tetap khusus test (terpisah satu sama lain, tidak memakai .env produksi).
putenv('APP_KEY=' . str_repeat('ab', 32));
putenv('DATA_ENCRYPTION_KEY=' . str_repeat('cd', 32));
putenv('DOCUMENT_ENCRYPTION_KEY=' . str_repeat('ef', 32));
