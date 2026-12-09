<?php

declare(strict_types=1);

if (!function_exists('e')) {
    /** Escape untuk output HTML (teks & atribut). */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
