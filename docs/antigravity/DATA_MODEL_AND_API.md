# DATA MODEL & API — Revisi MotoGuard

> Rancangan ini adalah target perubahan. Sebelum migration ditulis, periksa schema aktual dan semua query/repository yang bergantung pada kolom lama.

## 1. Prinsip migrasi

- Tambahkan migration baru dengan nomor berikutnya; jangan mengedit `001_init.sql` atau migration yang sudah pernah diterapkan.
- Migration harus dapat dijalankan otomatis dan aman untuk database yang sudah berisi data demo.
- Tidak melakukan `DROP TABLE`/`DROP COLUMN` pada tahap awal.
- Pertahankan HMAC NIK/HP yang sudah ada; jangan membuat kolom NIK plaintext.
- Tambah role `penyewa` dan relasi user ke renter dengan migrasi yang aman.
- Pastikan setiap data penyewa dapat dihubungkan ke akun penyewa tepat satu kali.

## 2. Perubahan tabel existing

### `users`

- Tambahkan role `penyewa` pada enum atau ubah role ke model permission yang lebih extensible tanpa memutus compatibility.
- Tambahkan `renter_id INT UNSIGNED NULL` dengan unique index dan FK ke `renters(id)`.
- Untuk role `penyewa`, `renter_id` wajib terisi setelah proses pembuatan profil selesai.
- Untuk admin/petugas, `renter_id` harus NULL.
- Pastikan account provisioning berjalan dalam transaction: create user + renter + related profile, rollback bila salah satu gagal.

### `renters`

Pertahankan kolom existing yang dibutuhkan. Tambahkan hanya yang diperlukan:

- status account/profile bila diperlukan, terpisah dari status verifikasi;
- alamat domisili dalam bentuk ciphertext/nonce atau referensi ke `renter_locations`;
- nomor HP terenkripsi (bila nomor harus ditampilkan/dihubungi), sambil mempertahankan `phone_hmac` dan `phone_masked` untuk matching/UI;
- timestamp verifikasi dan reviewer ID bila belum tersedia.

Jangan menyimpan NIK mentah. Jangan menganggap kode wilayah pada NIK sebagai alamat atau koordinat.

## 3. Tabel baru yang disarankan


### `renter_private_data`

Simpan field identitas yang perlu dibaca kembali hanya dalam satu payload terenkripsi, bukan plaintext di tabel utama.

```text
renter_id INT UNSIGNED PK/FK
payload_ciphertext MEDIUMBLOB NOT NULL
payload_nonce VARBINARY(12) NOT NULL
payload_tag VARBINARY(16) NOT NULL
key_version SMALLINT UNSIGNED NOT NULL
updated_at DATETIME(3) NOT NULL
```

Payload JSON minimal: `full_name`, `birth_date`, `gender`, dan `phone_number`. `renters` menyimpan kode, HMAC NIK/HP, nilai masked, status verifikasi, status blacklist, risk score, dan metadata operasional. Bila pencarian nama diperlukan, gunakan blind index HMAC keyed untuk pencarian exact; jangan menyimpan nama plaintext sebagai kolom pencarian.

Buat repository/service khusus untuk dekripsi setelah authorization check. Jangan mengembalikan payload mentah ke controller yang tidak membutuhkan seluruh field.

Untuk data lama, buat command backfill PHP yang membutuhkan `DATA_ENCRYPTION_KEY`: baca record lama, enkripsi payload, verifikasi dekripsi, alihkan seluruh repository ke tabel privat, lalu buat kolom plaintext lama nullable dan kosongkan setelah semua record sukses. Proses harus idempotent, per-batch, memiliki dry-run, dan tidak menulis nilai PII ke output/log. Jangan melakukan backfill enkripsi menggunakan SQL biasa dan jangan fallback plaintext ketika key tidak ada. Jangan menyelesaikan deployment jika masih ada nama/tanggal lahir/nomor HP plaintext pada kolom legacy.

### `renter_locations`

Satu penyewa dapat memiliki lokasi pendaftaran dan beberapa versi titik rumah.

Field konseptual:

```text
id BIGINT UNSIGNED PK
renter_id INT UNSIGNED FK
location_type ENUM('registration','home')
source ENUM('browser_gps','browser_gps_at_home','map_pin','admin_pin')
payload_ciphertext MEDIUMBLOB NOT NULL
payload_nonce VARBINARY(12) NOT NULL
payload_tag VARBINARY(16) NOT NULL
key_version SMALLINT UNSIGNED NOT NULL
accuracy_m DECIMAL(9,2) NULL
captured_at DATETIME(3) NULL
received_at DATETIME(3) NOT NULL
is_current TINYINT(1) NOT NULL DEFAULT 1
verification_status ENUM('unverified','reviewed','rejected') NOT NULL DEFAULT 'unverified'
reviewed_by INT UNSIGNED NULL
reviewed_at DATETIME(3) NULL
created_at DATETIME(3) NOT NULL
updated_at DATETIME(3) NOT NULL
```

`payload_ciphertext` berisi JSON terenkripsi seperti latitude, longitude, alamat, dan catatan lokasi. Enkripsi menggunakan AES-256-GCM; nonce/tag dan AAD mengikuti implementasi helper teruji. Jangan simpan latitude/longitude plaintext pada kolom lain.

Constraint/index:

- index `(renter_id, location_type, is_current)`;
- FK ke `renters`;
- FK reviewer ke `users` bila sesuai;
- pastikan hanya satu lokasi current per `renter_id + location_type` melalui transaction/constraint yang sesuai.

Lokasi pendaftaran sebaiknya immutable setelah terkirim; bila dikoreksi admin, buat versi baru dan audit. Titik rumah boleh diperbarui oleh penyewa melalui alur yang tercatat.

### `renter_documents`

```text
id BIGINT UNSIGNED PK
renter_id INT UNSIGNED FK
document_type ENUM('ktp','sim_c','selfie')
storage_key VARCHAR(190) UNIQUE NOT NULL
mime_type VARCHAR(100) NOT NULL
file_size_bytes INT UNSIGNED NOT NULL
ciphertext_sha256 CHAR(64) NOT NULL
file_nonce VARBINARY(12) NOT NULL
file_auth_tag VARBINARY(16) NOT NULL
key_version SMALLINT UNSIGNED NOT NULL
status ENUM('pending_review','approved','rejected','deleted') NOT NULL
uploaded_at DATETIME(3) NOT NULL
reviewed_by INT UNSIGNED NULL
reviewed_at DATETIME(3) NULL
review_note VARCHAR(500) NULL
created_at DATETIME(3) NOT NULL
updated_at DATETIME(3) NOT NULL
```

- `storage_key` bukan path publik dan bukan nama file asli.
- Simpan file terenkripsi di private storage; database hanya menyimpan metadata.
- Jangan menyimpan konten file di database kecuali ada alasan yang terdokumentasi.
- Jangan menyimpan OCR result berupa NIK lengkap.

### `consent_records`

```text
id BIGINT UNSIGNED PK
renter_id INT UNSIGNED FK
consent_type ENUM('identity_documents','registration_location','home_location')
policy_version VARCHAR(40) NOT NULL
purpose_text_hash CHAR(64) NOT NULL
accepted_at DATETIME(3) NOT NULL
withdrawn_at DATETIME(3) NULL
created_at DATETIME(3) NOT NULL
```

Simpan versi pemberitahuan dan waktu persetujuan. Jangan merekam isi PII pada field consent. Pisahkan persetujuan lokasi dari persetujuan dokumen identitas.

### `audit_logs`

```text
id BIGINT UNSIGNED PK
actor_user_id INT UNSIGNED NULL
action VARCHAR(80) NOT NULL
entity_type VARCHAR(50) NOT NULL
entity_id VARCHAR(64) NULL
result ENUM('success','denied','failure') NOT NULL
reason VARCHAR(500) NULL
request_id VARCHAR(64) NULL
created_at DATETIME(3) NOT NULL
```

Audit log append-only untuk aplikasi; jangan beri role normal hak update/delete. Jangan masukkan NIK, alamat, koordinat, token, dokumen, password atau payload sensitif ke `reason`.

### `rental_requests` (opsional bila status pengajuan tidak cukup di `rentals`)

Pilih satu model konsisten:

- gunakan `rentals.status='dipesan'` sebagai pengajuan yang menunggu admin, **atau**
- buat tabel `rental_requests` bila perlu memisahkan request yang belum menjadi transaksi.

Jangan menduplikasi state pada dua tabel tanpa aturan sinkronisasi. Pilih model paling sederhana setelah audit `RentalController` dan tests.

## 4. API target

Semua API menggunakan session auth dan CSRF untuk mutasi. Semua endpoint customer mengambil renter ID dari session user yang sudah terhubung ke `users.renter_id`.

### Publik/penyewa

| Method | Endpoint | Tujuan |
|---|---|---|
| GET | `/register` | Form pendaftaran akun |
| POST | `/api/customer/register` | Membuat akun + profil dalam satu transaksi |
| GET | `/customer` | Dashboard penyewa sendiri |
| GET/PATCH | `/api/customer/profile` | Baca/perbarui profil sendiri |
| POST | `/api/customer/documents` | Upload dokumen dengan validasi + enkripsi |
| GET | `/api/customer/documents/{id}` | Hanya metadata/status milik sendiri; jangan otomatis mengunduh dokumen |
| POST | `/api/customer/locations/registration` | Simpan titik pendaftaran setelah consent |
| POST | `/api/customer/locations/home` | Simpan titik rumah/alamat setelah consent |
| GET | `/api/customer/rentals` | Riwayat sewa milik sendiri |
| POST | `/api/customer/rental-requests` | Ajukan sewa |

### Admin/petugas

| Method | Endpoint | Tujuan |
|---|---|---|
| GET | `/admin` | Dashboard operasional |
| GET | `/api/admin/renters` | Daftar penyewa dengan data minimal/masked |
| GET | `/api/admin/renters/{id}` | Detail penyewa sesuai role |
| GET | `/api/admin/renters/{id}/documents` | Metadata dokumen |
| GET | `/api/admin/documents/{id}/content` | Preview/download privat; role check + re-auth + audit |
| POST | `/api/admin/renters/{id}/verify` | Approve/reject + alasan |
| GET | `/api/admin/locations` | Koordinat hanya setelah role check dan dekripsi server-side |
| PATCH | `/api/admin/renters/{id}/home-location` | Koreksi titik oleh petugas berwenang; wajib alasan/audit |
| GET/POST/PATCH | `/api/admin/units` | Manajemen armada |
| GET/POST/PATCH | `/api/admin/rentals` | Pengajuan dan transaksi |
| POST | `/api/admin/rentals/{id}/return` | Pengembalian dan catatan kondisi |
| GET | `/api/admin/incidents` | Insiden operasional |

Nama endpoint final boleh mengikuti konvensi router existing, tetapi role/ownership requirement tidak boleh berubah.

## 5. Kriteria API lokasi

- `GET /api/admin/locations` tidak boleh dapat dipanggil penyewa.
- Panggil permission check sebelum dekripsi payload.
- Response hanya memuat data yang dibutuhkan peta: renter code, nama seperlunya, jenis titik, lat, lng, source, accuracy, captured_at, status pemeriksaan, dan relasi unit aktif bila diperlukan.
- Tambahkan pagination atau viewport/bounds filter bila dataset bertambah; jangan mengirim seluruh data tanpa batas.
- Response header: `Cache-Control: private, no-store`, `Pragma: no-cache`.
- Jangan menyimpan respons di localStorage/sessionStorage.
- Jangan menulis request/response body ke log.
- Error untuk role tidak berhak harus `403` atau respons yang tidak membocorkan keberadaan data.

## 6. Penghapusan fitur finansial/telematics

- Hilangkan route, menu, dan endpoint `/rekap` dari aplikasi operasional.
- Biaya sewa, denda keterlambatan, dan biaya tambahan manual yang dibutuhkan pada transaksi boleh tetap pada `rentals`.
- Hilangkan endpoint GPS ingest, engine command, live positions dan replay dari production routes.
- Jangan drop tabel `positions`, `unit_live`, `commands`, `devices`, `sim_control`, `zones`, atau `alerts` pada migration awal. Tandai legacy dan hapus hanya setelah audit dependensi/backup serta persetujuan pemilik.

## 7. Error dan response

Pertahankan format error existing jika memungkinkan. Jangan memasukkan field sensitif dalam response validation. ID resource harus opaque/acak bila cocok dengan struktur aplikasi; setiap ID tetap wajib authorization check untuk mencegah IDOR.
