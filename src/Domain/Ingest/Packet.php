<?php

declare(strict_types=1);

namespace MotoGuard\Domain\Ingest;

/** Satu paket posisi yang sudah dinormalisasi (UTC, km/j, derajat). */
final class Packet
{
    /** @param array<string, mixed> $attrs */
    public function __construct(
        public readonly string $deviceId,
        public readonly \DateTimeImmutable $recordedAt,
        public readonly float $lat,
        public readonly float $lng,
        public readonly int $speedKmh,
        public readonly int $heading,
        public readonly ?int $battery = null,
        public readonly ?bool $charging = null,
        public readonly ?bool $ignition = null,
        public readonly ?int $accuracyM = null,
        public readonly array $attrs = [],
    ) {}

    /** @param array<string, mixed> $attrs */
    public function withAttrs(array $attrs): self
    {
        return new self(
            $this->deviceId,
            $this->recordedAt,
            $this->lat,
            $this->lng,
            $this->speedKmh,
            $this->heading,
            $this->battery,
            $this->charging,
            $this->ignition,
            $this->accuracyM,
            $attrs + $this->attrs,
        );
    }
}
