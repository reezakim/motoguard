<?php

declare(strict_types=1);

namespace MotoGuard\Ingest;

final class IngestResult
{
    public const STORED = 'stored';
    public const RATE_LIMITED = 'rate_limited';
    public const OUTLIER = 'outlier';
    public const STALE = 'stale';

    public function __construct(
        public readonly string $status,
        public readonly string $deviceId,
        public readonly ?int $unitId,
        public readonly ?int $positionId = null,
    ) {}
}
