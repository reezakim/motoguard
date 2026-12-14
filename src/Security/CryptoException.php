<?php

declare(strict_types=1);

namespace MotoGuard\Security;

/** Kegagalan enkripsi/dekripsi atau kunci tidak tersedia (wajib fail-closed). */
final class CryptoException extends \RuntimeException {}
