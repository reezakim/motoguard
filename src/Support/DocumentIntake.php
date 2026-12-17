<?php

declare(strict_types=1);

namespace MotoGuard\Support;

use MotoGuard\Http\HttpException;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Security\ImageSanitizer;

/** Terima satu unggahan dokumen identitas: validasi, bersihkan gambar, simpan terenkripsi. */
final class DocumentIntake
{
    public function __construct(private DocumentRepo $repo) {}

    /**
     * @param array<string, mixed>|null $file entri $_FILES, atau ['name', 'error', 'content'] di test
     *
     * @return array<string, mixed> metadata dokumen tersimpan
     */
    public function accept(int $renterId, string $docType, ?array $file): array
    {
        $err = [];
        if (!in_array($docType, DocumentRepo::TYPES, true)) {
            $err['document_type'] = 'Jenis dokumen harus ktp, sim_c, atau selfie.';
        }
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err['file'] = 'Pilih berkas gambar JPG, PNG, atau WebP (maksimal 5 MB).';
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
            $clean = ImageSanitizer::sanitize($rawBytes, (string) ($file['name'] ?? ''));

            return $this->repo->storeForRenter($renterId, $docType, $clean['bytes'], $clean['mime']);
        } finally {
            // File temp berisi gambar identitas polos: hapus.
            if ($tmpPath !== '' && is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }
}
