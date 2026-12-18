<?php

declare(strict_types=1);

namespace MotoGuard\Http;

/**
 * Aksi massal dari tabel: ambil daftar id, jalankan aksi per baris, kumpulkan yang berhasil
 * dan yang dilewati beserta alasannya (aturan yang sama dengan aksi satu per satu).
 */
final class Bulk
{
    public const MAX = 200;
    public const CONFIRM = 'HAPUS';

    /** @return list<int> */
    public static function ids(Request $req): array
    {
        $raw = $req->input('ids');
        $ids = is_array($raw) ? array_values(array_unique(array_filter(
            array_map(static fn(mixed $v): int => is_numeric($v) ? (int) $v : 0, $raw),
            static fn(int $v): bool => $v > 0,
        ))) : [];
        if ($ids === []) {
            throw HttpException::validation(['ids' => 'Pilih minimal satu baris.']);
        }
        if (count($ids) > self::MAX) {
            throw HttpException::validation(['ids' => sprintf('Maksimal %d baris sekali jalan, sekarang %d.', self::MAX, count($ids))]);
        }

        return $ids;
    }

    /** Penghapusan massal wajib mengetik HAPUS, sama seperti hapus satu yang mengetik kode. */
    public static function confirmDelete(Request $req): void
    {
        if (strtoupper($req->str('confirm')) !== self::CONFIRM) {
            throw HttpException::validation(['confirm' => 'Ketik ' . self::CONFIRM . ' untuk menghapus.']);
        }
    }

    /**
     * @param list<int>                                            $ids
     * @param callable(int): array{label: string, result: string} $one   aksi per baris; lempar HttpException untuk melewati
     * @param callable(int): string                                $label nama baris untuk daftar yang dilewati
     */
    public static function run(array $ids, callable $one, callable $label): Response
    {
        $done = [];
        $skipped = [];
        foreach ($ids as $id) {
            try {
                $done[] = ['id' => $id] + $one($id);
            } catch (HttpException $e) {
                if ($e->status >= 500) {
                    throw $e;
                }
                $skipped[] = ['id' => $id, 'label' => $label($id), 'reason' => $e->getMessage()];
            }
        }

        return Response::json(['ok' => true, 'done' => $done, 'skipped' => $skipped]);
    }
}
