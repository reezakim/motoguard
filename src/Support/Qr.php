<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR sebagai SVG inline tanpa atribut style (CSP style-src 'self'); warna diatur lewat CSS `.qr`. */
final class Qr
{
    public static function svg(string $data, string $label): string
    {
        $matrix = (new QRCode(new QROptions(['addQuietzone' => true])))->addByteSegment($data)->getQRMatrix();
        $size = $matrix->getSize();
        $path = '';
        for ($y = 0; $y < $size; ++$y) {
            for ($x = 0; $x < $size; ++$x) {
                if ($matrix->check($x, $y)) {
                    $path .= "M{$x} {$y}h1v1h-1z";
                }
            }
        }

        return sprintf(
            '<svg class="qr" viewBox="0 0 %1$d %1$d" role="img" aria-label="%2$s" shape-rendering="crispEdges"><path d="%3$s"/></svg>',
            $size,
            htmlspecialchars($label, ENT_QUOTES),
            $path,
        );
    }
}
