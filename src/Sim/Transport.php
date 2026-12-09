<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

/** Pengirim HTTP ke /ingest (jalur sama dengan perangkat asli). */
interface Transport
{
    /**
     * @param array<string, string> $params
     *
     * @return array<string, mixed>|null JSON balasan, null bila gagal
     */
    public function send(string $url, array $params, string $method = 'GET'): ?array;
}
