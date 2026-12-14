<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\ConsentRepo;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Security\DocumentStorage;
use MotoGuard\Security\ImageSanitizer;

/**
 * Unggah & metadata dokumen identitas milik penyewa yang login (`ktp`, `sim_c`, `selfie`).
 * File divalidasi ketat, di-reencode GD (hapus EXIF), dienkripsi AES-256-GCM, disimpan di luar webroot.
 */
final class CustomerDocumentController
{
    public const MAX_UPLOADS_PER_HOUR = 12;

    public function __construct(private App $app) {}

    private function renterId(Request $req): int
    {
        $id = $req->attrs['renter_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            throw HttpException::forbidden('Profil penyewa tidak terhubung ke sesi Anda.');
        }

        return $id;
    }

    private function repo(): DocumentRepo
    {
        return new DocumentRepo($this->app->db(), $this->app->clock(), new DocumentStorage());
    }

    /** GET /api/customer/documents — hanya daftar metadata dokumen milik sendiri (tanpa raw binary). */
    public function index(Request $req): Response
    {
        $renterId = $this->renterId($req);

        return Response::json(['documents' => $this->repo()->listMetadataForRenter($renterId)])
            ->withHeader('Cache-Control', 'private, no-store');
    }

    /** GET /api/customer/documents/{id} — hanya metadata/status milik sendiri, tidak pernah mengunduh file. */
    public function show(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $docId = (int) $req->param('id');
        $row = $this->repo()->findRecord($docId);
        if ($row === null || (int) $row['renter_id'] !== $renterId) {
            throw HttpException::notFound('Dokumen tidak ditemukan.');
        }

        return Response::json([
            'document' => [
                'id' => (int) $row['id'],
                'document_type' => (string) $row['document_type'],
                'mime_type' => (string) $row['mime_type'],
                'file_size_bytes' => (int) $row['file_size_bytes'],
                'status' => (string) $row['status'],
                'uploaded_at' => (string) $row['uploaded_at'],
                'reviewed_at' => $row['reviewed_at'],
                'review_note' => $row['review_note'],
            ],
        ])->withHeader('Cache-Control', 'private, no-store');
    }

    /** POST /api/customer/documents — multipart upload `file` + `document_type` + `consent=1`. */
    public function upload(Request $req): Response
    {
        $renterId = $this->renterId($req);
        $userId = (int) $req->attrs['user']['id'];
        $repo = $this->repo();

        if ($repo->countRecentUploads($renterId) >= self::MAX_UPLOADS_PER_HOUR) {
            throw HttpException::tooManyRequests(600, 'Terlalu banyak unggahan dokumen dalam 1 jam terakhir.');
        }

        $docType = $req->str('document_type');
        $err = [];
        if (!in_array($docType, DocumentRepo::TYPES, true)) {
            $err['document_type'] = 'Jenis dokumen harus ktp, sim_c, atau selfie.';
        }
        if (!filter_var($req->input('consent', false), FILTER_VALIDATE_BOOL)) {
            $err['consent'] = 'Persetujuan pemrosesan dokumen identitas wajib dicentang.';
        }

        $file = $req->files['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err['file'] = 'Pilih berkas gambar JPG, PNG, atau WebP (maksimal 5 MB).';
        }
        if ($err !== []) {
            throw HttpException::validation($err, 'Unggahan dokumen belum valid.');
        }
        \assert(is_array($file));

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $origName = (string) ($file['name'] ?? '');
        $rawBytes = null;
        if ($tmpPath !== '' && is_file($tmpPath)) {
            $rawBytes = @file_get_contents($tmpPath);
        } elseif (isset($file['content']) && is_string($file['content'])) {
            // Jalur in-memory untuk pengujian unit/integrasi tanpa $_FILES PHP SAPI.
            $rawBytes = $file['content'];
        }
        if (!is_string($rawBytes)) {
            throw HttpException::validation(['file' => 'Berkas unggahan tidak dapat dibaca.']);
        }

        try {
            $sanitized = ImageSanitizer::sanitize($rawBytes, $origName);
            (new ConsentRepo($this->app->db(), $this->app->clock()))->record($renterId, 'identity_documents');
            $meta = $repo->storeForRenter($renterId, $docType, $sanitized['bytes'], $sanitized['mime']);
        } finally {
            // Bersihkan file temp plaintext apabila ada.
            if ($tmpPath !== '' && is_file($tmpPath) && !isset($file['keep_tmp'])) {
                @unlink($tmpPath);
            }
        }

        $this->app->audit()->record($userId, 'document_uploaded', 'renter_document', $meta['id'], 'success', "type={$docType}");

        return Response::json(['ok' => true, 'document' => $meta], 201)
            ->withHeader('Cache-Control', 'private, no-store');
    }
}
