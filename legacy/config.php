<?php
declare(strict_types=1);

define('APP_NAME', 'MOTO-GUARD');
define('APP_SUBTITLE', 'SPK TELEMATICS');
define('SPK_ENGINE_VERSION', 'v4.2');
define('DEFAULT_TIMEZONE', 'Asia/Jakarta');

// Aturan SPK R4 (Kompensasi Luar Zona)
define('R4_HOURLY_RATE', 20000); // Rp 20.000 / jam
define('SPEED_LIMIT_SAFE', 70);  // 70 km/j

date_default_timezone_set(DEFAULT_TIMEZONE);