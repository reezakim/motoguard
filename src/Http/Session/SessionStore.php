<?php

declare(strict_types=1);

namespace MotoGuard\Http\Session;

interface SessionStore
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value): void;

    public function remove(string $key): void;

    /** Ganti id sesi (wajib saat login, cegah session fixation). */
    public function regenerate(): void;

    public function destroy(): void;

    public function id(): string;
}
