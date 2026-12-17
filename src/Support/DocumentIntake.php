<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use MotoGuard\Http\HttpException;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Security\ImageSanitizer;

/** Terima satu lampiran identitas: validasi, bersihkan gambar (PDF disimpan apa adanya), simpan terenkripsi. */
final class DocumentIntake
{
    public function __construct(private DocumentRepo $repo) {}

    /**
     * @param array<string, mixed>|null $file entri $_FILES, atau ['name', 'error', 'content'] di test
     *
     * @return array<string, mixed> metadata dokumen tersimpan
     */
    public function accept(int $renterId, string $docType, ?array $file, ?string $label = null): array
    {
        $err = [];
        if (!isset(DocumentRepo::TYPES[$docType])) {
            $err['document_type'] = 'Pilih jenis lampiran.';
        }
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err['file'] = 'Pilih berkas JPG, PNG, WebP, atau PDF (maksimal 5 MB).';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Unggahan dokumen belum valid.');
        }
        \assert($file !== null);

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $rawBytes = null;
        if ($tmpPath !== '' && is_file($tmpPath)) {
            $rawBytes = @file_get_contents($tmpPath);
        } elseif (isset($file['content']) && is_string($file['content'])) {
            $rawBytes = $file['content'];
        }
        if (!is_string($rawBytes)) {
            throw HttpException::validation(['file' => 'Berkas unggahan tidak dapat dibaca.']);
        }

        try {
            $name = (string) ($file['name'] ?? '');
            $clean = preg_match('/\.pdf$/i', $name) === 1 ? self::pdf($rawBytes) : ImageSanitizer::sanitize($rawBytes, $name);
            $label = $docType === 'lainnya' && trim((string) $label) !== '' ? mb_substr(trim((string) $label), 0, 80) : null;

            return $this->repo->storeForRenter($renterId, $docType, $clean['bytes'], $clean['mime'], $label);
        } finally {
            // File temp berisi gambar identitas polos: hapus.
            if ($tmpPath !== '' && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * PDF tidak dirender atau diubah di server; hanya ukuran dan tanda tangan berkas yang diperiksa.
     *
     * @return array{bytes: string, mime: string}
     */
    private static function pdf(string $bytes): array
    {
        if (strlen($bytes) > ImageSanitizer::MAX_BYTES) {
            throw HttpException::validation(['file' => 'Ukuran berkas melebihi batas maksimum 5 MB.']);
        }
        if (!str_starts_with($bytes, '%PDF-')) {
            throw HttpException::validation(['file' => 'Isi berkas bukan PDF.']);
        }

        return ['bytes' => $bytes, 'mime' => 'application/pdf'];
    }
}
