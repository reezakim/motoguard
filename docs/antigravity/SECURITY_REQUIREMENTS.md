# SECURITY REQUIREMENTS — Perlindungan Data Pelanggan MotoGuard

> Persyaratan ini bersifat wajib. Fitur pengumpulan data pribadi tidak boleh dirilis ke production sebelum kontrol dan test minimum lulus.

## 1. Data dan tingkat sensitivitas

| Data | Kategori | Perlakuan |
|---|---|---|
| NIK | Sangat sensitif | Jangan simpan plaintext. Pertahankan HMAC untuk pencocokan dan masked value untuk UI. |
| Foto KTP/SIM | Sangat sensitif | Simpan terenkripsi di private storage di luar webroot. Akses melalui controller berizin dan audit. |
| Selfie | Sangat sensitif/biometrik | Simpan terenkripsi, akses terbatas, tujuan dan retensi jelas. Jangan kirim ke AI pihak ketiga pada MVP. |
| Nomor HP | Pribadi | Enkripsi nilai yang perlu ditampilkan/dihubungi; HMAC blind index untuk duplikasi. Masking di tampilan umum. |
| Alamat rumah dan koordinat | Sangat sensitif | Enkripsi sebelum disimpan, akses admin-only/least privilege, jangan masukkan log atau URL. |
| Lokasi pendaftaran | Pribadi sensitif | Enkripsi, one-shot capture, timestamp/source/accuracy, akses terbatas. |
| Tanggal lahir/nama | Pribadi | Minimalkan paparan, validasi akses, hindari di log/URL dan data demo. |
| Password | Kredensial | Hash Argon2id; jangan pernah disimpan atau dicatat plaintext. |
| Sesi/token/keys | Rahasia autentikasi | Rahasiakan, rotasi sesuai prosedur, tidak masuk Git/log. |

## 2. Autentikasi dan otorisasi

### Role

Gunakan setidaknya `admin`, `petugas`, dan `penyewa`.

- Default-deny untuk route dan API baru.
- Periksa role di backend pada setiap request; jangan mengandalkan sidebar/visibility frontend.
- Penyewa hanya dapat membaca/mengubah resource miliknya berdasarkan hubungan `user_id -> renter_id` dari sesi.
- Jangan menerima `renter_id` dari body sebagai bukti kepemilikan.
- Admin dapat mengelola semua penyewa.
- Petugas mendapat hak minimum untuk tugas operasional. Akses dokumen dan koordinat presisi harus dibatasi sesuai permission dan dicatat.
- Penyewa tidak boleh mengakses `/api/live`, `/api/units`, data penyewa lain, alert internal, audit, file privat pelanggan lain, atau pengaturan admin.

### Login dan sesi

Pertahankan Argon2id, login rate limit dan session ID rotation yang sudah ada. Periksa dan tingkatkan:

- cookie `Secure`, `HttpOnly`, `SameSite=Lax` atau lebih ketat, path `/`, tanpa Domain bila memungkinkan;
- HTTPS untuk seluruh sesi;
- session ID diregenerasi setelah login dan perubahan privilege;
- idle timeout dan absolute timeout yang masuk akal (target awal: admin 20 menit idle/8 jam absolute; penyewa 30 menit idle/12 jam absolute, dapat dikonfigurasi);
- logout menginvalidasi sesi di server dan menghapus cookie;
- re-authentication untuk membuka dokumen identitas, mengubah password/email, mengubah lokasi rumah, mengubah role, blacklist, dan aksi sensitif;
- jangan menerima session ID via URL.

MFA admin wajib sebelum production. Gunakan implementasi/library TOTP atau WebAuthn yang terpelihara; jangan menulis algoritma kriptografi sendiri. Recovery code disimpan dalam bentuk hash dan hanya ditampilkan sekali.

## 3. Perlindungan password, NIK, dan PII

- Pertahankan `password_hash()` dengan Argon2id dan `password_needs_rehash()`.
- NIK harus diproses in-memory untuk validasi; simpan HMAC dan masked value saja. Jangan simpan hasil OCR berupa NIK mentah.
- Nomor HP yang diperlukan untuk kontak disimpan dalam bentuk terenkripsi. HMAC digunakan untuk deteksi duplikasi; masking digunakan untuk UI.
- Nama lengkap, tanggal lahir, dan gender yang dikumpulkan untuk verifikasi harus dipindahkan ke payload privat terenkripsi (lihat `DATA_MODEL_AND_API.md`). Jangan biarkan field plaintext lama menjadi sumber data permanen setelah proses backfill diverifikasi. Gunakan blind index HMAC untuk pencarian exact bila dibutuhkan; jangan membuat indeks plaintext baru.
- `APP_KEY` saat ini dipakai untuk HMAC NIK/HP. Jangan gunakan key ini untuk enkripsi file/data dan jangan mengganti key tanpa rencana migrasi HMAC.
- Tambahkan key enkripsi terpisah untuk PII/lokasi dan dokumen (mis. `DATA_ENCRYPTION_KEY`, `DOCUMENT_ENCRYPTION_KEY`). Key minimal 256-bit random, disimpan sebagai secret environment/secret manager, tidak di database, tidak di Git. Tambahkan key/setting storage dan backup ke `.env.example` sebagai nama variabel kosong, bukan nilai rahasia.
- Gunakan AES-256-GCM melalui ekstensi OpenSSL PHP yang telah dipastikan aktif pada image runtime. Tambahkan deklarasi `ext-openssl` pada `composer.json` dan pemeriksaan startup. Nonce harus acak dan unik per operasi; simpan authentication tag; gunakan AAD yang mengikat ciphertext dengan jenis record dan ID pemilik. Jangan membuat algoritma kriptografi sendiri.
- Bila key tidak tersedia/salah, fitur baca/tulis data terenkripsi harus gagal tertutup (fail closed), bukan fallback plaintext.
- Buat prosedur rotasi key dan migrasi ciphertext tanpa kehilangan akses data.
- Jangan menampilkan koordinat/address di query string, error detail, log, analytics, atau pesan toast.

## 4. Upload dan penyimpanan dokumen

- Storage berada di luar `public/`, misalnya volume Docker khusus `/var/lib/motoguard/private/` dengan permission minimum.
- Tidak ada direct static URL untuk file. Download/preview hanya lewat controller yang melakukan auth, role check, ownership/permission check, re-auth bila perlu, dan audit.
- Gunakan nama file acak yang dibuat server; jangan gunakan nama asli sebagai path.
- Batasi ukuran file (default awal 5 MB per file, konfigurasi server juga harus konsisten).
- MVP menerima format yang benar-benar diperlukan saja: JPEG/PNG/WebP; PDF tidak perlu diterima sampai pipeline pemeriksaan PDF aman tersedia. Tolak SVG, HTML, JS, ZIP, executable, file dengan ekstensi ganda, dan tipe yang tidak dikenal.
- Validasi extension allowlist, `finfo` MIME, signature/magic bytes, ukuran, dan hasil decode/re-encode image; jangan percaya `Content-Type` dari browser.
- Bila GD tersedia, decode lalu re-encode gambar untuk membuang EXIF/metadata yang tidak diperlukan. Bila image processing gagal, tolak upload; jangan menyimpan file mentah sebagai fallback.
- Enkripsi file sebelum disimpan permanen. Hapus file plaintext sementara setelah selesai, termasuk saat error.
- Proteksi CSRF, authorization, rate limit dan batas jumlah upload.
- Jangan menampilkan dokumen dalam `<img src>` publik. Gunakan response privat `Cache-Control: no-store`, `Content-Disposition` yang aman, `X-Content-Type-Options: nosniff`, dan filename server-generated.
- Catat audit saat file dilihat/diunduh/diganti/dihapus, tanpa mencatat konten atau path filesystem.
- Bila kapasitas memungkinkan, tambahkan antivirus scanning lokal; jangan mengunggah dokumen ke scanner cloud tanpa penilaian dan izin.

## 5. Lokasi dan peta

- Kumpulkan lokasi hanya setelah tindakan dan persetujuan yang jelas.
- Gunakan one-shot `getCurrentPosition()`, bukan continuous tracking.
- Titik rumah dapat dipilih manual dan harus dilabeli sumbernya.
- Lokasi browser tidak otomatis membuktikan identitas atau alamat rumah.
- Data koordinat dan alamat dienkripsi sebelum disimpan.
- API peta hanya admin/role yang diberi izin; penyewa tidak menerima koordinat orang lain.
- `Cache-Control: private, no-store`; jangan cache response melalui CDN atau service worker.
- Jangan kirim alamat/koordinat ke geocoding/analytics pihak ketiga pada MVP.
- Jangan menggunakan lokasi sebagai sinyal risk scoring atau dasar blacklist.

## 6. Audit trail

Tambahkan audit event append-only untuk minimal:

- login berhasil/gagal dan logout;
- perubahan role/permission;
- melihat, mengunduh, mengganti, dan menghapus dokumen;
- melihat peta/lokasi presisi;
- membuat/mengubah lokasi rumah;
- verifikasi/penolakan penyewa;
- persetujuan/pembatalan/aktivasi/pengembalian sewa;
- penambahan/pencabutan blacklist;
- perubahan konfigurasi keamanan dan lokasi cabang.

Setiap event menyimpan actor_id, action, entity_type, entity_id, timestamp UTC, hasil, alasan bila relevan, serta correlation/request ID. Jangan simpan NIK, password, file contents, alamat lengkap, atau koordinat dalam audit payload. Batasi akses dan perubahan audit log.

## 7. Logging dan error handling

- Jangan log request body untuk endpoint registration, documents, profile, location, auth, atau verification.
- Jangan log NIK, nomor HP utuh, email jika tidak diperlukan, alamat, koordinat, password, cookie, token, encryption key atau file contents.
- Masking/redaction dilakukan sebelum data masuk logger.
- Pesan error publik bersifat generik; detail hanya di log aman tanpa PII.
- Hindari stack trace pada production.
- Tambahkan security event monitoring untuk kegagalan otorisasi berulang dan percobaan IDOR.

## 8. Database, jaringan, Docker, dan backup

- MySQL tidak boleh dipublikasikan ke internet; pertahankan internal Docker network.
- App DB user memakai least privilege; jangan gunakan root.
- Gunakan PDO prepared statements, validasi input, dan output escaping yang sudah ada.
- Production `APP_ENV=prod`, `DEMO_MODE=false`; simulator tidak dijalankan pada compose production.
- Jangan expose endpoint ingest/engine yang tidak dipakai.
- `.env` permission `600`, tidak masuk Git, secret tidak berada pada image build layer.
- Private upload volume tidak boleh di-mount ke DocumentRoot.
- Backup database dan private document volume harus terenkripsi sebelum disimpan di luar host. Rekomendasi implementasi gratis: `age` dengan public recipient (`BACKUP_AGE_RECIPIENT`); private identity key disimpan offline/terpisah dari VPS dan backup.
- Backup script wajib `umask 077`, menulis file `.age` saja, memvalidasi hasil enkripsi, dan gagal tertutup jika recipient/key tidak tersedia. Jangan membuat file `.sql`, `.sql.gz`, atau tar plaintext permanen di disk.
- File backup hanya dapat dibaca service account, permission minimal; rotasi dan retensi didefinisikan.
- Lakukan restore drill dengan `age -d` ke database/volume sementara. Backup yang belum pernah diuji restore bukan backup terverifikasi.
- Hapus/bersihkan buffer/temp file plaintext setelah proses selesai, termasuk saat error/interupsi.

## 9. Retensi dan penghapusan

Jangan menentukan retensi permanen secara default. Buat konfigurasi kebijakan yang dapat ditetapkan pemilik rental setelah kebutuhan operasional dan kewajiban hukum dikaji.

- Bedakan retensi dokumen identitas, selfie, data lokasi, profil akun, transaksi, dan audit.
- Berikan prosedur koreksi alamat/lokasi dan permintaan penghapusan.
- Setelah periode retensi berakhir, hapus file terenkripsi, key reference, dan data turunannya yang tidak wajib disimpan.
- Bila sebagian transaksi harus disimpan, minimalkan/anonymize bagian yang tidak diperlukan.
- Catat hasil penghapusan tanpa menyimpan kembali data sensitif yang dihapus.

## 10. Test keamanan minimum

Harus ada integration tests yang membuktikan:

- penyewa A tidak dapat melihat profil, dokumen, lokasi atau riwayat penyewa B;
- petugas tanpa izin tidak dapat melihat dokumen atau koordinat presisi;
- penyewa tidak dapat mengakses semua route admin meskipun menebak URL/API;
- pelanggan tidak dapat mengubah `renter_id` di body untuk mengakses resource lain;
- file tidak dapat diambil langsung melalui public URL atau path traversal;
- ekstensi/MIME palsu, file rusak, SVG/HTML, file terlalu besar dan ekstensi ganda ditolak;
- file yang disimpan bukan plaintext dan dekripsi gagal bila ciphertext/tag/key salah;
- API peta tidak di-cache dan tidak mengirim lokasi ke role tanpa izin;
- CSRF, rate limit, session fixation/rotation, logout, timeout, dan re-auth diuji;
- audit dibuat untuk aksi sensitif dan tidak memuat PII;
- backup terenkripsi dan restore dapat dilakukan melalui prosedur terdokumentasi.

## 11. Sumber standar teknis

Gunakan sebagai panduan implementasi, bukan pengganti threat modeling proyek:

- OWASP File Upload Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html
- OWASP Authorization Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html
- OWASP Session Management Cheat Sheet: https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html
- W3C Geolocation Recommendation: https://www.w3.org/TR/geolocation/
