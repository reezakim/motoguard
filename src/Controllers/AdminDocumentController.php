<?php

declare(strict_types=1);

namespace MotoGuard\Controllers;

use MotoGuard\App;
use MotoGuard\Http\HttpException;
use MotoGuard\Http\Request;
use MotoGuard\Http\Response;
use MotoGuard\Repo\DocumentRepo;
use MotoGuard\Repo\RenterRepo;
use MotoGuard\Security\DocumentStorage;
use MotoGuard\Support\DocumentIntake;

/**
 * Akses privat lampiran identitas bagi admin / petugas berizin `view_documents` (hapus: admin saja).
 * Preview/download wajib re-authentication terkini, header anti-cache, dan dicatat di audit log tanpa konten/path.
 */
final class AdminDocumentController
{
    public function __construct(private App $app) {}

    private function repo(): DocumentRepo
    {
        return new DocumentRepo($this->app->db(), $this->app->clock(), new DocumentStorage());
    }

    /** GET /api/admin/renters/{id}/documents — daftar metadata dokumen milik penyewa. */
    public function listForRenter(Request $req): Response
    {
        $renterId = (int) $req->param('id');
        if ((new RenterRepo($this->app->db()))->find($renterId) === null) {
            throw HttpException::notFound('Penyewa tidak ditemukan.');
        }
        $actorId = (int) $req->attrs['user']['id'];
        $docs = $this->repo()->listMetadataForRenter($renterId);
        $this->app->audit()->record($actorId, 'document_list_viewed', 'renter', $renterId, 'success', 'count=' . count($docs));

        return Response::json(['documents' => $docs])
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Pragma', 'no-cache');
    }

    /** POST /api/admin/renters/{id}/documents — unggah satu lampiran (multipart: document_type, label, file). */
    public function upload(Request $req): Response
    {
        $renterId = (int) $req->param('id');
        if ((new RenterRepo($this->app->db()))->find($renterId) === null) {
            throw HttpException::notFound('Penyewa tidak ditemukan.');
        }
        $file = $req->files['file'] ?? null;
        $doc = (new DocumentIntake($this->repo()))
            ->accept($renterId, $req->str('document_type'), is_array($file) ? $file : null, $req->str('label'));
        $this->app->audit()->record((int) $req->attrs['user']['id'], 'document_uploaded', 'renter_document', $doc['id'], 'success', sprintf('renter_id=%d;type=%s', $renterId, $doc['document_type']));

        return Response::json(['ok' => true, 'document' => $doc], 201);
    }

    /** POST /api/admin/documents/{id}/delete — hapus lunak oleh admin. */
    public function delete(Request $req): Response
    {
        $docId = (int) $req->param('id');
        $repo = $this->repo();
        $row = $repo->findRecord($docId) ?? throw HttpException::notFound('Dokumen tidak ditemukan.');
        $repo->softDelete($docId);
        $this->app->audit()->record((int) $req->attrs['user']['id'], 'document_deleted', 'renter_document', $docId, 'success', sprintf('renter_id=%d;type=%s', $row['renter_id'], $row['document_type']));

        return Response::json(['ok' => true, 'id' => $docId]);
    }

    /** GET /api/admin/documents/{id}/content — dekripsi & kirim berkas privat setelah role check + re-auth + audit. */
    public function content(Request $req): Response
    {
        $docId = (int) $req->param('id');
        $actorId = (int) $req->attrs['user']['id'];
        $doc = $this->repo()->readDecrypted($docId);
        if ($doc === null) {
            throw HttpException::notFound('Dokumen tidak ditemukan.');
        }
        $ext = match ($doc['mime_type']) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => 'jpg',
        };
        $this->app->audit()->record(
            $actorId,
            'document_viewed',
            'renter_document',
            $doc['id'],
            'success',
            sprintf('renter_id=%d;type=%s', $doc['renter_id'], $doc['document_type']),
        );

        return new Response(200, $doc['bytes'], [
            'Content-Type' => $doc['mime_type'],
            'Content-Length' => (string) strlen($doc['bytes']),
            'Content-Disposition' => sprintf('inline; filename="doc-%d.%s"', $doc['id'], $ext),
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** POST /api/admin/documents/{id}/review — setujui atau tolak dokumen hasil pemeriksaan manual. */
    public function review(Request $req): Response
    {
        $docId = (int) $req->param('id');
        $repo = $this->repo();
        $row = $repo->findRecord($docId);
        if ($row === null) {
            throw HttpException::notFound('Dokumen tidak ditemukan.');
        }
        $status = $req->str('status');
        if (!in_array($status, ['approved', 'rejected'], true)) {
            throw HttpException::validation(['status' => 'Status pemeriksaan harus approved atau rejected.']);
        }
        $note = mb_substr($req->str('note'), 0, 500);
        if ($status === 'rejected' && mb_strlen($note) < 5) {
            throw HttpException::validation(['note' => 'Tulis alasan penolakan dokumen minimal 5 karakter.']);
        }
        $actorId = (int) $req->attrs['user']['id'];
        $repo->review($docId, $status, $actorId, $note);
        $this->app->audit()->record($actorId, 'document_reviewed', 'renter_document', $docId, 'success', "status={$status}");

        return Response::json(['ok' => true, 'id' => $docId, 'status' => $status]);
    }
}
