# IMPLEMENTATION PLAN — Tahap Revisi MotoGuard

## Prinsip

Kerjakan berurutan. Jangan membuat seluruh modul sekaligus. Setiap fase memiliki acceptance criteria dan test. Jika ada bagian keamanan yang belum siap, jangan rilis ke production.

## Phase 0 — Audit dan baseline

### Pekerjaan

- Jalankan test dan lint sebelum perubahan.
- Audit seluruh route, middleware, repositories, templates, JS, migrations, Docker Compose, backup, dan seed.
- Buat daftar dependensi GPS/telemetry dan seluruh titik yang menampilkan data sintetis.
- Buat matriks route-role untuk admin, petugas, dan penyewa.
- Konfirmasi tidak ada data pribadi riil pada seed/fixtures.

### Output

- `docs/antigravity/REPO_AUDIT.md` atau update dokumen ini dengan hasil audit aktual.
- Baseline hasil `composer test`, `composer lint`, `scripts/smoke.sh`.
- Daftar file yang akan berubah.

### Acceptance

- Tidak ada perubahan behavior sebelum baseline dicatat.
- Fitur yang bergantung GPS teridentifikasi secara lengkap.

## Phase 1 — Role dan portal penyewa

### Pekerjaan

- Tambahkan role `penyewa` secara backward-compatible.
- Hubungkan satu akun penyewa ke satu record `renters`.
- Implementasikan register/login/logout customer.
- Terapkan ownership checks di semua route/API customer.
- Sediakan dashboard customer: profil, status verifikasi, pengajuan, dan riwayat sewa sendiri.
- Ubah route admin agar menolak role `penyewa`.
- Tambahkan test IDOR dan role isolation.

### Acceptance

- Penyewa dapat membuat akun dan profil.
- Penyewa A tidak dapat membaca/ubah data penyewa B dengan mengganti ID URL/body.
- Penyewa tidak dapat membuka seluruh menu/API admin.
- Admin/petugas existing tetap dapat login dan menjalankan operasional.

## Phase 2 — Lokasi pendaftaran dan titik rumah

### Pekerjaan

- Implementasikan form consent dan lokasi pendaftaran one-shot.
- Implementasikan titik rumah via peta manual dan opsi get-current-location saat pengguna sedang di rumah.
- Simpan `source`, `accuracy_m`, waktu capture, dan waktu penerimaan.
- Simpan alamat/koordinat terenkripsi.
- Implementasikan perubahan titik rumah dengan audit log.
- Bangun `/lokasi` atau `/admin/lokasi` dengan marker cabang, pendaftaran, dan rumah.
- Terapkan filter, detail marker, dan label statis/non-live.

### Acceptance

- Tidak ada pemanggilan `watchPosition()`.
- Izin lokasi ditanyakan hanya setelah interaksi pengguna.
- Penolakan izin tidak membuat data lokasi palsu dan tersedia fallback manual.
- Peta tidak menampilkan lokasi motor berjalan.
- Koordinat tidak muncul di URL, log, browser storage, atau cache publik.

## Phase 3 — Dokumen dan keamanan data

### Pekerjaan

- Tambahkan private storage di luar webroot.
- Implementasikan allowlist upload, validasi signature, batas ukuran, re-encode gambar dan enkripsi.
- Implementasikan preview/download melalui controller privat.
- Tambahkan encryption helper AES-256-GCM menggunakan key terpisah dari HMAC key.
- Enkripsi nama, tanggal lahir, nomor HP, alamat dan koordinat melalui private data repository sesuai rancangan; backfill data lama dengan command PHP idempotent.
- Tambahkan audit log untuk view/download/verification/location.
- Perkuat session timeout, re-authentication, admin MFA, dan rate limits.
- Amankan backup database/dokumen dengan `age` (atau skema enkripsi setara yang terdokumentasi), tanpa file dump plaintext di disk, dan uji prosedur restore.

### Acceptance

- File tidak ada di public webroot dan ciphertext tersimpan di disk.
- Akses file tanpa role yang benar ditolak.
- Salah key atau ciphertext rusak gagal tertutup.
- Tidak ada PII di log.
- Backup terenkripsi dan restore test berhasil.

## Phase 4 — Revisi alur rental dan armada

### Pekerjaan

- Pertahankan CRUD armada, status tersedia/disewa/perawatan/nonaktif.
- Tambahkan pengajuan sewa oleh penyewa dan persetujuan admin.
- Pastikan unit tidak double-booking dan status hanya berubah setelah proses yang valid.
- Pertahankan pengembalian, denda keterlambatan, kondisi motor, catatan, dan risk events yang terbukti.
- Ubah insiden menjadi insiden operasional non-GPS.
- Hilangkan geofence otomatis, signal loss, overspeed, remote engine, dan R4 otomatis dari alur production.
- Hilangkan menu/route rekap keuangan.

### Acceptance

- Sewa hanya dapat diaktifkan admin setelah penyewa lolos verifikasi.
- Status unit dan transaksi konsisten.
- Keterlambatan tetap terdeteksi dari timestamp sewa/pengembalian.
- Biaya tambahan manual wajib punya alasan dan actor.
- Tidak ada insiden palsu dari simulator di production.

## Phase 5 — Demo, deploy, dokumentasi dan hardening

### Pekerjaan

- Pertahankan simulator GPS hanya untuk development/demo lokal dengan banner jelas dan data sintetis.
- Production compose tidak menjalankan simulator; `DEMO_MODE=false`.
- Disable/guard endpoint telematics dan engine command di production.
- Perbarui `README.md`, `docs/PRODUCT.md`, `docs/ARCH.md`, `docs/DECISIONS.md`, `docs/PROGRESS.md`, dan `docs/DEPLOY.md`.
- Jalankan test/lint/smoke dan security checklist.
- Review backup/restore, secret handling, permissions volume dan Cloudflare caching.

### Acceptance

- Tidak ada endpoint GPS tidak terautentikasi yang aktif pada production.
- Peta admin hanya memuat lokasi statis penyewa/cabang.
- Portal penyewa tidak dapat mengakses data admin/pelanggan lain.
- Semua data demo ditandai sintetis.
- Dokumen deploy menjelaskan env keys dan private volume.

## Perintah verifikasi yang sudah ada

Jalankan dari root repository sesuai Docker Compose project:

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec app composer test
docker compose -f compose.yaml -f compose.dev.yaml exec app composer lint
scripts/smoke.sh
```

Sesuaikan perintah dengan lingkungan yang benar-benar digunakan. Jangan menyalin token/secret ke output laporan.

## Laporan akhir Antigravity

Untuk setiap fase, tulis:

1. Ringkasan pekerjaan.
2. File yang ditambah/diubah.
3. Migration dan dampaknya pada data lama.
4. Test baru dan test yang dijalankan beserta hasilnya.
5. Hasil pemeriksaan role/IDOR/file/location security.
6. Risiko atau bagian yang belum selesai.
7. Instruksi menjalankan dan memverifikasi fitur.

Jangan menyatakan siap production jika MFA, private storage, encryption key management, authorization test, backup encryption, dan restore drill belum memenuhi persyaratan.
