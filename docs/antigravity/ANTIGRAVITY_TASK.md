# ANTIGRAVITY TASK — Revisi Produk MotoGuard

> **Task utama untuk Google Antigravity.** Baca semua file di folder `docs/antigravity/` sebelum melakukan perubahan.

## 1. Tujuan

Revisi MotoGuard menjadi aplikasi operasional rental motor yang memiliki dua portal:

- **Portal Penyewa**: registrasi akun, pengisian identitas, unggah dokumen, input lokasi pendaftaran dan titik rumah, pengajuan sewa, serta melihat status dan riwayat sewa miliknya sendiri.
- **Dashboard Admin/Petugas**: mengelola penyewa, memeriksa dokumen, menyetujui pengajuan, mengelola armada dan transaksi, melihat peta lokasi penyewa, menangani keterlambatan/insiden operasional, serta memproses pengembalian.

Produk ini **bukan** aplikasi pelacak motor real-time. Tidak ada GPS fisik kendaraan dan tidak ada pelacakan pergerakan motor selama masa sewa.

## 2. Batasan keras / non-negotiable

- DILARANG menambahkan integrasi GPS tracker fisik, Traccar Client, Traccar Server, SIM card, MQTT, telematics, perangkat IoT, atau pembelian hardware.
- DILARANG menyebut titik pendaftaran atau titik rumah sebagai lokasi motor.
- DILARANG mengklaim lokasi rumah telah terverifikasi hanya karena browser GPS berhasil mengambil koordinat.
- DILARANG mengambil koordinat dari NIK. NIK bukan GPS dan tidak menunjukkan lokasi aktual seseorang.
- DILARANG menggunakan `watchPosition()` untuk tracking terus-menerus. Lokasi pendaftaran diambil satu kali (`getCurrentPosition()`) setelah tindakan eksplisit pengguna.
- DILARANG mengirim KTP, SIM, selfie, NIK, nomor HP, alamat rumah, atau koordinat pribadi ke API OCR/geocoding/AI pihak ketiga pada MVP.
- DILARANG menyimpan file KTP/SIM/selfie di `public/`, direktori asset, atau URL statis.
- DILARANG mengekspos lokasi penyewa kepada penyewa lain atau pengunjung publik.
- DILARANG menyimpan NIK mentah dalam database, log, URL, telemetry, atau pesan error. Pertahankan prinsip HMAC + masked value yang sudah ada.
- DILARANG memasukkan data nyata pelanggan ke seed, fixture, screenshot, atau demo.
- Jangan menambahkan laporan keuangan/rekap pendapatan ke menu atau scope produk.
- Jangan menghapus tabel/data lama secara destruktif hanya karena fitur GPS tidak dipakai. Lakukan deprecation bertahap dan migrasi non-destruktif.
- Jangan melakukan rewrite seluruh aplikasi atau mengganti stack. Pertahankan PHP 8.5, MySQL 8.4, vanilla JS, Leaflet, dan struktur custom framework yang sudah ada.
- Jangan melakukan commit Git otomatis. Perubahan cukup dikerjakan dan dilaporkan.

## 3. Repository yang harus dipahami terlebih dahulu

Sebelum coding, audit minimal:

- `README.md`
- `docs/PRODUCT.md`, `docs/ARCH.md`, `docs/DECISIONS.md`, `docs/PROGRESS.md`, `docs/DEPLOY.md`
- `src/App.php`, `src/Auth/Auth.php`, `src/Http/Session/PhpSession.php`, `src/Http/Request.php`
- `src/Controllers/RenterController.php`, `RentalController.php`, `ArmadaController.php`, `PageController.php`
- `src/Repo/RenterRepo.php`, `RentalRepo.php`, `UnitRepo.php`
- `templates/pages/penyewa.php`, `sewa.php`, `armada.php`, `home.php`, `insiden.php`, `rekap.php`
- `public/assets/js/`, khususnya `map.js`, `live.js`, `fleet.js`, `sewa.js`, `penyewa.js`
- seluruh `migrations/*.sql` dan test yang terkait Auth, Renter, Rental, Armada, API, dan Worker
- `legacy/moto_guard_interactive_prototype_1_5.html`

Buat audit singkat sebelum modifikasi: komponen yang bisa dipakai ulang, komponen yang perlu dinonaktifkan, potensi breaking change, dan test yang sudah tersedia. Jangan menebak struktur yang belum diperiksa.

## 4. Kondisi repo saat ini

Repo saat ini menggunakan PHP 8.5 tanpa framework, MySQL 8.4, vanilla JS, Leaflet, Docker Compose, PDO prepared statements, CSRF, sesi PHP, Argon2id, rate limit login, HMAC NIK/HP, simulator GPS, GPS ingest, posisi kendaraan, geofence, insiden telematics, replay, remote engine command, dan halaman `/rekap`.

Beberapa fitur GPS menggunakan simulator sintetis dan bukan data perangkat fisik. Revisi harus memisahkan demo lama dari aplikasi operasional baru.

## 5. Revisi perilaku sistem

### 5.1 Portal Penyewa

Buat alur publik yang aman:

1. Buat akun dengan email dan password.
2. Lengkapi nama, nomor HP, tanggal lahir, dan data yang diperlukan untuk verifikasi.
3. Unggah foto KTP, SIM C, dan selfie.
4. Ambil lokasi pendaftaran satu kali setelah penjelasan dan persetujuan lokasi.
5. Isi alamat rumah/domisili dan pilih titik rumah di peta. Sediakan pin manual; tombol lokasi perangkat harus memiliki instruksi “gunakan hanya saat berada di rumah”.
6. Tampilkan ringkasan lokasi dan sumbernya sebelum dikirim.
7. Kirim pendaftaran ke admin dengan status `menunggu_verifikasi` atau status existing yang setara.
8. Penyewa dapat melihat status pengajuan, data profil miliknya, dan riwayat sewanya sendiri.

Jika izin lokasi ditolak atau browser tidak mendukung geolocation, penyewa tetap dapat melanjutkan dengan pin manual. Catat metode pengambilan; jangan membuat koordinat palsu.

### 5.2 Dashboard Admin

- Ringkasan penyewa menunggu verifikasi, pengajuan sewa, unit tersedia/disewa, dan keterlambatan.
- Manajemen data penyewa dan pemeriksaan KTP/SIM/selfie melalui endpoint privat yang diautentikasi.
- Keputusan verifikasi selalu memiliki petugas, waktu, dan alasan/catatan.
- Manajemen armada: CRUD unit, status tersedia/disewa/perawatan/nonaktif.
- Manajemen pengajuan dan siklus penyewaan.
- Peta lokasi penyewa: marker cabang, lokasi pendaftaran, dan titik rumah. Tidak ada marker posisi motor.
- Insiden operasional: keterlambatan, tidak hadir saat pengembalian, dokumen perlu diperiksa, dan kejadian yang dicatat petugas.
- Pengembalian: waktu, kondisi kendaraan, catatan, denda keterlambatan, biaya tambahan manual dengan alasan, dan pembaruan risk score.
- Hilangkan menu dan route laporan keuangan/rekap pendapatan.

### 5.3 Pantau Armada / Peta

Ubah halaman peta utama dari “Peta Live Kendaraan” menjadi dashboard operasional/peta lokasi penyewa. Judul, legenda, tooltip, empty state, waktu update, dan status wajib secara eksplisit menyatakan bahwa titik bersifat statis/tercatat.

Pada setiap detail marker tampilkan seperlunya:

- nama/kode penyewa;
- alamat domisili (hanya admin/role yang berwenang);
- lokasi pendaftaran dan timestamp;
- titik rumah, sumber, tingkat akurasi, dan status pemeriksaan manual;
- unit motor yang sedang disewa (sebagai relasi transaksi, bukan posisi motor).

Jika motor sedang disewa, tampilkan relasi `motor X sedang disewa oleh penyewa Y` di panel. Jangan memindahkan marker motor ke titik rumah penyewa dan jangan menyebutnya “lokasi motor”.

### 5.4 Fitur GPS lama

- Matikan GPS ingest, endpoint engine command, replay rute, peta live kendaraan, signal-lost, battery-cut, overspeed, geofence otomatis, dan simulasi pergerakan sebagai fitur produksi.
- Jangan menghapus kode atau tabel lama sebelum dipastikan tidak dipakai oleh test/migrasi. Beri feature flag/deprecation yang aman.
- Simulator hanya boleh berjalan pada development/demo dengan data sintetis dan banner “SIMULASI — BUKAN LOKASI NYATA”.
- Pastikan compose produksi tidak menjalankan simulator dan `DEMO_MODE=false` secara default.
- Endpoint telematics tanpa autentikasi tidak boleh aktif di production. Bila perlu mempertahankan untuk demo, batasi melalui konfigurasi environment development saja.
- Jangan menawarkan remote engine cut di UI maupun API produksi.

## 6. Keamanan adalah kriteria selesai

Implementasikan seluruh kontrol di `SECURITY_REQUIREMENTS.md`. Prioritas paling tinggi:

1. Role-based access control dan ownership check di server untuk setiap halaman/API.
2. File KTP/SIM/selfie private, terenkripsi, di luar webroot, tidak dapat diakses dengan menebak URL.
3. Dokumen, nama lengkap, tanggal lahir, nomor HP, alamat dan koordinat terenkripsi sebelum disimpan; NIK tetap HMAC + masked tanpa plaintext.
4. Tidak ada NIK/nomor HP/alamat/koordinat di log.
5. Sesi aman, CSRF, rate limiting, MFA admin, re-auth untuk aksi sensitif.
6. Audit log untuk view/download dokumen dan akses/perubahan lokasi.
7. Backup database/dokumen terenkripsi (mis. age), tanpa dump plaintext tertinggal, dan prosedur restore yang diuji.
8. Default-deny: rute yang belum diberi izin harus ditolak.
9. Tidak boleh ada data pelanggan nyata di lingkungan demo/test.
10. Jangan aktifkan production sebelum checklist keamanan dan pengujian otorisasi lulus.

Jika implementasi kriptografi atau storage belum dapat dibuat dengan aman, jangan membuat fallback plaintext. Hentikan fitur terkait, berikan alasan, dan laporkan blocker.

## 7. Data model dan API

Ikuti `DATA_MODEL_AND_API.md`. Gunakan migration SQL baru berurutan, jangan edit migration lama yang sudah pernah diterapkan. Pertahankan kompatibilitas data lama sejauh mungkin.

Semua endpoint portal penyewa harus menggunakan identitas pengguna dari sesi, bukan `renter_id` dari request sebagai dasar otorisasi. `renter_id` pada request hanya boleh dipakai setelah ownership check atau role admin check.

Semua endpoint peta harus memeriksa role sebelum melakukan dekripsi dan mengirim koordinat. API lokasi harus `Cache-Control: private, no-store`.

## 8. Design system dan prototipe

- Gunakan prototipe halaman 1–5 sebagai acuan visual dan alur, tetapi perbaiki konten yang bergantung GPS.
- Pertahankan token CSS, IBM Plex, komponen, responsivitas, aksesibilitas keyboard, dan gaya visual existing.
- Jangan menyalin angka demo (misalnya skor 94%, titik GPS, plat, nama, atau alert) sebagai data sungguhan.
- Pisahkan tampilan penyewa dari admin. Penyewa tidak boleh melihat sidebar/admin controls.
- Jangan tampilkan data sensitif di browser sebelum diperlukan.

## 9. Cara kerja Antigravity

1. Audit kode dan laporkan rencana file yang akan dibuat/diubah.
2. Implementasikan per fase sesuai `IMPLEMENTATION_PLAN.md`.
3. Setiap fase harus memiliki migration, test, dan dokumentasi yang relevan.
4. Jalankan `composer test`, `composer lint`, dan `scripts/smoke.sh` setelah perubahan terkait.
5. Tambahkan integration test untuk role isolation, IDOR, private document access, lokasi, dan customer self-service.
6. Jangan menyelesaikan fase dengan placeholder yang terlihat seolah-olah nyata.
7. Jangan menghapus/menyembunyikan test existing hanya agar test suite hijau.
8. Update `README.md`, `docs/PRODUCT.md`, `docs/ARCH.md`, `docs/DECISIONS.md`, `docs/PROGRESS.md`, dan `docs/DEPLOY.md` agar tidak lagi menjanjikan GPS kendaraan di production.
9. Pada akhir setiap fase, laporkan file berubah, migration, test, hasil test, sisa risiko, dan instruksi menjalankan aplikasi.

## 10. Definisi selesai

Task belum selesai hanya karena tampilan berubah. Selesai jika:

- portal penyewa dan admin benar-benar dipisah;
- pelanggan tidak dapat mengakses data pelanggan lain;
- lokasi pendaftaran dan titik rumah dikumpulkan dengan sumber/akurasi/waktu yang jelas;
- peta hanya menampilkan lokasi statis penyewa dan cabang;
- tidak ada klaim GPS motor real-time;
- dokumen identitas dan koordinat/alamat terlindungi;
- endpoint telematics tidak aktif di production;
- menu laporan keuangan tidak ada;
- test, lint, smoke test, dan checklist keamanan lulus;
- dokumentasi produk/deploy sesuai implementasi.
