# MotoGuard

Aplikasi operasional rental motor yang dipakai admin/petugas (tanpa portal penyewa).

> **Catatan Kejujuran Ruang Lingkup:** MotoGuard **tidak** memasang GPS di motor dan **tidak** bisa mematikan mesin. Yang bisa dilacak hanya **HP penyewa**, lewat aplikasi Traccar Client, dengan persetujuannya, **selama masa sewa saja**. Bila HP ditinggal atau mati, posisi motor tidak diketahui. Peta Lokasi Penyewa (`/lokasi`) tetap statis.

Stack: PHP 8.5 + Apache (tanpa framework, `ext-openssl`, `ext-fileinfo`, `ext-gd`), MySQL 8.4, vanilla JS + Leaflet, Docker Compose, Cloudflare Tunnel, backup terenkripsi `age`.

## Fitur Utama

- **Dashboard Admin/Petugas (`/`, `/lokasi`, `/penyewa`, `/armada`, `/sewa`, `/ketersediaan`, `/insiden`)**:
  - Verifikasi identitas dan dokumen privat secara manual (akses konten dokumen wajib izin `view_documents` + re-autentikasi + audit).
  - Peta Lokasi Penyewa statis (cabang, lokasi pendaftaran, titik rumah; wajib izin `view_precise_location`, `Cache-Control: private, no-store`, dicatat audit tanpa koordinat).
  - Manajemen armada, aktivasi/serah terima sewa, deteksi keterlambatan berbasis timestamp (`end_at`), pencatatan insiden operasional manual, pengembalian + pemeriksaan kondisi + biaya tambahan manual beralasan, dan pembaruan skor risiko (R1–R3, R6) serta blacklist.
  - Pelacakan HP penyewa (`GPS_TRACKING=true`): `/ingest/osmand` hanya menerima HP yang terikat ke sewa aktif; posisi dihapus 30 hari setelah sewa selesai. `/demo*` hanya di dev (`DEMO_SIM=true`). Laporan keuangan (`/rekap`) sudah dihapus.

## Keamanan Data Pelanggan

- RBAC default-deny (`admin`, `petugas` dengan permission granular); akun lain tidak bisa masuk.
- NIK disimpan hanya sebagai HMAC-SHA256 + masked (tidak pernah plaintext).
- Identitas privat (`renter_private_data`), lokasi (`renter_locations`), dan secret MFA (`user_mfa`) dienkripsi AES-256-GCM dengan `DATA_ENCRYPTION_KEY`; dokumen privat dienkripsi dengan `DOCUMENT_ENCRYPTION_KEY` (keduanya terpisah dari `APP_KEY`, fail-closed bila kunci hilang).
- MFA TOTP (RFC 6238 via `spomky-labs/otphp`) + recovery codes ber-hash Argon2id, re-autentikasi untuk aksi sensitif, idle & absolute session timeouts per role, redaksi PII otomatis pada logger, dan audit log append-only.
- Backup DB + private storage terenkripsi `age` (`scripts/backup.sh`) dan restore drill (`scripts/restore-drill.sh`).

## Menjalankan Secara Lokal (Dev)

```bash
cp .env.example .env
chmod 600 .env
# Isi kunci acak pada .env:
#   APP_KEY=$(openssl rand -hex 32)
#   DATA_ENCRYPTION_KEY=$(openssl rand -hex 32)
#   DOCUMENT_ENCRYPTION_KEY=$(openssl rand -hex 32)
#   DB_PASS=$(openssl rand -hex 24)
#   MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
#   BACKUP_AGE_RECIPIENT=age1...  (hasil age-keygen, simpan private key offline)

docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec app composer lint
docker compose -f compose.yaml -f compose.dev.yaml exec app composer test
scripts/smoke.sh
```

Lihat [docs/DEPLOY.md](docs/DEPLOY.md) untuk panduan deployment produksi VPS + Cloudflare Tunnel, backfill data privat (`bin/backfill-private-data.php`), dan prosedur backup/restore terenkripsi.
