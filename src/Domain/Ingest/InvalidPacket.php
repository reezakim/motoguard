<?php

declare(strict_types=1);

namespace MotoGuard\Domain\Ingest;

final class InvalidPacket extends \InvalidArgumentException
{
    /** @param array<string, string> $fields */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Paket posisi tidak valid: ' . implode(' ', $fields));
    }
}
