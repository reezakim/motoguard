# REPOSITORY AUDIT — Baseline sebelum revisi

> **Diperbarui oleh Phase 0 Audit aktual pada 2026-12-14.** Baseline test, lint, inspeksi runtime, daftar dependensi GPS/telematics, matriks route-role, dan audit PII seed/fixture telah diverifikasi langsung terhadap repository di `/home/pikat/motoguard` tanpa mengubah perilaku aplikasi.

## 1. Stack dan struktur yang ditemukan

- PHP `>=8.5`, tanpa framework, PSR-4 namespace `MotoGuard\`.
- MySQL `8.4`, PDO dengan exception mode dan emulated prepares dinonaktifkan.
- Frontend vanilla JavaScript dan CSS token existing.
- Leaflet untuk peta.
- Docker Compose untuk app, database, worker, simulator, dan Cloudflare Tunnel.
- PHPUnit 12, PHPStan level 6, PHP-CS-Fixer.
- Folder utama: `src/`, `templates/`, `public/assets/`, `migrations/`, `tests/`, `docs/`, `legacy/`.

## 2. Fitur yang sudah ada (berdasarkan source dan dokumentasi)

- Login admin/petugas.
- Password hashing Argon2id, rate limit login 5 percobaan/15 menit, session ID rotation saat login.
- CSRF middleware untuk POST yang memakai session.
- HMAC + masked value untuk NIK dan nomor HP.
- CRUD armada.
- Data penyewa, pemeriksaan NIK R1, duplikasi R2, blacklist R3, dan selfie checklist manual.
- Alur sewa, ketersediaan, pengembalian, denda dan risk event.
- Peta live dari tabel `positions`/`unit_live`, GPS ingest, simulator, geofence, alert, replay, engine command.
- Halaman `/rekap` untuk transaksi/pendapatan.
- Backup MySQL melalui `mysqldump | gzip` dan rotasi tujuh file.

## 3. Batasan existing yang relevan untuk revisi

| Area | Kondisi yang ditemukan | Implikasi |
|---|---|---|
| Portal penyewa | Belum ada registrasi/login khusus penyewa. | Harus menambah role/relasi akun dan flow customer. |
| Auth role | `users.role` hanya `admin`/`petugas`. | Perlu menambah `penyewa` dan middleware authorization. |
| Middleware route | Route admin umumnya menggunakan middleware sesi yang memeriksa login, bukan permission matrix per role. | Wajib tambah role gate dan ownership check server-side. |
| Relasi akun-renter | `users` belum memiliki `renter_id`. | Buat relasi 1:1 yang aman. |
| Upload | `Request::fromGlobals()` membaca `$_POST`/JSON, belum memetakan `$_FILES`. | Perlu desain upload aman; jangan menyimpan file di public. |
| Dokumen | Form `/penyewa` saat ini hanya menerima field teks dan checkbox selfie; belum ada file KTP/SIM/selfie upload. | Fitur dokumen adalah pekerjaan baru, bukan sekadar mengubah UI. |
| Lokasi penyewa | `renters` belum memiliki tabel lokasi pendaftaran/titik rumah. | Tambahkan penyimpanan khusus yang terenkripsi. |
| Nomor HP | HMAC + masked value tersedia; nilai nomor HP utuh tidak disimpan untuk ditampilkan kembali. | Portal dapat memerlukan field nomor terenkripsi jika admin perlu menghubungi penyewa. |
| NIK | HMAC + masked value, bukan plaintext. | Pertahankan. Jangan menambah penyimpanan NIK mentah. |
| Peta utama | `/` memakai `/api/live` dan posisi dari `positions`/`unit_live`. | Revisi jadi peta titik lokasi statis penyewa/cabang. |
| GPS ingest | `/ingest/osmand` tidak memakai sesi/CSRF; identitas berdasarkan device ID. | Nonaktifkan pada production karena tidak dibutuhkan. |
| Simulator | `compose.yaml` memiliki service simulator; `.env.example` memulai `DEMO_MODE=true`. | Pisahkan ke dev/demo; production default false dan tidak menjalankan simulator. |
| Engine command | Endpoint remote engine command tersedia. | Hilangkan/guard pada production; tidak relevan tanpa hardware. |
| Geofence/R4/R5 | Rules bergantung pada data posisi dan simulator. | Hapus dari alur produksi; pertahankan keterlambatan berdasarkan `end_at`. |
| Finance | `/rekap` dan API rekap menampilkan pendapatan. | Hapus dari navigasi/route produk sesuai scope baru. |
| Backup | `scripts/backup.sh` menghasilkan `.sql.gz` plaintext (gzip bukan enkripsi). | Wajib tambah encryption-at-rest untuk backup dan uji restore. |

## 4. File penting untuk implementasi

### Routing dan auth

- `src/App.php`
- `src/Auth/Auth.php`
- `src/Http/Session/PhpSession.php`
- `src/Http/Request.php`
- `src/Http/Csrf.php`

### Penyewa dan transaksi

- `src/Controllers/RenterController.php`
- `src/Controllers/RentalController.php`
- `src/Repo/RenterRepo.php`
- `src/Repo/RentalRepo.php`
- `templates/pages/penyewa.php`
- `templates/pages/sewa.php`
- `public/assets/js/penyewa.js`
- `public/assets/js/sewa.js`

### Peta dan armada

- `src/Controllers/PageController.php`
- `src/Controllers/ApiLiveController.php`
- `src/Controllers/ArmadaController.php`
- `templates/pages/home.php`
- `templates/pages/armada.php`
- `public/assets/js/map.js`
- `public/assets/js/live.js`
- `public/assets/js/fleet.js`

### Deployment dan data

- `migrations/*.sql`
- `compose.yaml`
- `compose.dev.yaml`
- `.env.example`
- `scripts/backup.sh`
- `docs/DEPLOY.md`

## 5. Keputusan migrasi yang aman

- Pertahankan data lama dan migration lama.
- Tambahkan migration baru untuk role customer, relasi akun, lokasi, dokumen, consent, dan audit.
- Jangan menganggap seluruh isi tabel GPS bisa langsung dihapus; pertahankan untuk kompatibilitas/demo sampai semua dependency selesai diaudit.
- Jangan menampilkan data GPS lama sebagai keadaan kendaraan saat ini. Bila histori lama masih terlihat dalam demo, beri label simulasi/legacy dengan jelas.
- Buat perubahan production sebagai fail-closed: endpoint telematics tidak terdaftar/404 saat feature flag dimatikan.

## 6. Temuan keamanan yang harus ditangani

1. Role middleware saat ini belum cukup untuk portal dengan data pelanggan; semua route sesi perlu dicek ulang per role.
2. File upload dan private document storage belum ada.
3. Lokasi pendaftaran dan alamat rumah belum ada; harus dilindungi dengan enkripsi dan access checks.
4. Backup `.sql.gz` belum terenkripsi.
5. Demo/simulator aktif secara default dalam compose/example config; production perlu mematikan.
6. PII tertentu seperti nama/tanggal lahir tersedia sebagai field database plaintext saat ini. Evaluasi minimisasi, enkripsi disk/backup, akses terbatas, dan strategi enkripsi field tanpa merusak flow existing.
7. Audit trail untuk akses dokumen/lokasi presisi belum tampak dalam skema awal.
8. Session idle timeout saat ini 12 jam; pertimbangkan timeout lebih pendek sesuai `SECURITY_REQUIREMENTS.md`.

## 7. Jangan salah menyimpulkan

- Simulator yang sudah ada **bukan** GPS fisik dan bukan bukti aplikasi sudah mampu melacak motor nyata.
- Koordinat di tabel `positions` adalah data telematics/simulasi lama; bukan lokasi penyewa.
- Checkbox selfie saat ini bukan face recognition atau liveness detection.
- HMAC NIK bukan enkripsi dokumen dan tidak memungkinkan NIK asli ditampilkan kembali.
- Adanya halaman peta bukan berarti lokasi rumah penyewa sudah tersedia.


---

## 8. Hasil Verifikasi Baseline Aktual (Phase 0 — 2026-12-14)

### 8.1 Test, Lint, dan Runtime

| Pemeriksaan | Hasil | Detail |
|---|---|---|
| `composer test` (PHPUnit 12.5.48, PHP 8.5.13) | **LULUS** | `OK (171 tests, 15070 assertions)` dalam ~42 dtk terhadap DB `motoguard_test` |
| `composer lint` — PHPStan level 6 | **LULUS** | `[OK] No errors` (`src`, `bin`, `public`, `tests`) |
| `composer lint` — PHP-CS-Fixer 3.95.33 | **LULUS** | `Found 0 of 134 files that can be fixed` |
| Health & HTTP baseline (`motoguard-app-1`) | **LULUS** | `GET /healthz` → `200 {"ok":true,"db":true}`; `GET /api/live` (tanpa sesi) → `401`; `GET /login` → `200` (berisi token `_csrf`) |
| `scripts/smoke.sh` (default `localhost:8080`) | **CATATAN** | Stack aktif saat ini berjalan menggunakan `compose.yaml` (mode prod via `cloudflared`, tanpa port host `127.0.0.1:8080`). Smoke full tidak dijalankan terhadap DB prod agar tidak memodifikasi tabel `users` produksi; akan dijalankan pada stack dev (`compose.dev.yaml`) pada fase implementasi. |

### 8.2 Temuan Lingkungan Runtime & Blocker Teknis yang Harus Ditangani

1. **Ekstensi PHP di image `motoguard-app:latest` (PHP 8.5.13)**:
   - Tersedia: `openssl`, `fileinfo`, `sodium`, `pdo_mysql`, `pcntl`.
   - **Belum terpasang**: `ext-gd` (dibutuhkan pada Phase 3 untuk decode/re-encode JPEG/PNG/WebP guna menghapus EXIF/metadata dan memvalidasi gambar; `Dockerfile` perlu ditambah `libjpeg/libpng/libwebp` + `docker-php-ext-install gd`).
   - `composer.json` belum mendeklarasikan `ext-openssl` dan `ext-fileinfo` (dan `ext-gd` untuk Phase 3).
2. **`Permissions-Policy` di `src/Http/Kernel.php:120`**:
   - Saat ini mengirim `Permissions-Policy: camera=(), microphone=(), geolocation=()` untuk semua respons.
   - Pada Phase 2, header ini akan memblokir `navigator.geolocation.getCurrentPosition()` di portal penyewa; perlu diubah menjadi `geolocation=(self)` secara selektif pada halaman lokasi penyewa (tetap `geolocation=()` pada halaman admin/lainnya).
3. **Enkripsi Backup (`age`)**:
   - Biner `age` belum terpasang di host VPS; diperlukan pada Phase 3 untuk mengenkripsi backup DB + private document volume (`.age`) dan melakukan restore drill.
4. **Status Container Saat Ini (`docker compose ps`)**:
   - `motoguard-app-1`, `motoguard-db-1`, `motoguard-worker-1`, `motoguard-simulator-1`, `motoguard-cloudflared-1` sedang berjalan.
   - `compose.yaml` (produksi) masih menjalankan service `simulator` dan `.env.example` masih menyetel `DEMO_MODE=true`.
5. **Upload & Request**:
   - `src/Http/Request.php` (`fromGlobals()`) belum menangkap `$_FILES` — perlu dukungan file upload yang terisolasi untuk Phase 3.
   - `src/Http/Session/PhpSession.php` memakai `IDLE_SEC = 12 * 3600` dan belum memiliki absolute timeout atau pemisahan timeout admin (20 mnt idle / 8 jam absolute) vs penyewa (30 mnt idle / 12 jam absolute).
   - `src/Http/Kernel.php:81` memiliki tombol fallback `"Ke Peta Live"` pada halaman error.
6. **Git Working Tree**:
   - Sudah ada perubahan lokal sebelum Phase 0 (perubahan S5 yang belum di-commit di working tree). Tidak dilakukan `git commit` otomatis sesuai instruksi.

---

## 9. Matriks Route-Role (Eksisting vs Target)

Saat ini seluruh route berautentikasi di `src/App.php` hanya memakai middleware `Auth::middleware()` tanpa pemeriksaan role (`admin`/`petugas` diperlakukan identik dan role `penyewa` belum ada). Target default-deny:

### 9.1 Route Publik & Auth

| Method | Route | Publik | `penyewa` | `petugas` | `admin` | Catatan / Fase |
|---|---|---|---|---|---|---|
| GET | `/healthz` | Ya | Ya | Ya | Ya | Healthcheck |
| GET/POST | `/login` | Ya | Redirect `/customer` | Redirect `/admin` | Redirect `/admin` | Phase 1: redirect sesuai role |
| POST | `/logout` | 401/302 | Ya (CSRF) | Ya (CSRF) | Ya (CSRF) | Invalidate sesi & cookie |
| GET | `/register` | Ya | Redirect `/customer` | 403/Redirect | 403/Redirect | Phase 1: registrasi penyewa |
| POST | `/api/customer/register` | Ya (CSRF+RL) | 403 | 403 | 403 | Phase 1: transaksi atomic user+renter |

### 9.2 Portal Penyewa (Ownership-Bound via `session.user -> users.renter_id`)

| Method | Route | Publik | `penyewa` | `petugas` | `admin` | Catatan / Fase |
|---|---|---|---|---|---|---|
| GET | `/customer` (+ sub-tab status/katalog/riwayat) | 302 `/login` | Milik sendiri | 403 | 403 | Phase 1 |
| GET/PATCH | `/api/customer/profile` | 401 | Milik sendiri | 403 | 403 | Phase 1; Phase 3 enkripsi PII |
| POST | `/api/customer/locations/registration` | 401 | Milik sendiri (consent) | 403 | 403 | Phase 2 |
| POST | `/api/customer/locations/home` | 401 | Milik sendiri (consent+re-auth ubah) | 403 | 403 | Phase 2–3 |
| POST | `/api/customer/documents` | 401 | Milik sendiri (consent) | 403 | 403 | Phase 3 |
| GET | `/api/customer/documents/{id}` | 401 | Metadata milik sendiri | 403 | 403 | Phase 3 (tanpa raw binary otomatis) |
| GET | `/api/customer/units` / katalog | 401 | Katalog tersedia saja | 403 | 403 | Phase 1/4 (tanpa data penyewa lain) |
| GET | `/api/customer/rentals` | 401 | Milik sendiri | 403 | 403 | Phase 1 |
| POST | `/api/customer/rental-requests` | 401 | Milik sendiri (wajib `lolos` & non-blacklist) | 403 | 403 | Phase 1/4 |

### 9.3 Dashboard & API Admin / Petugas (Tolak `penyewa` dengan `403`)

| Method | Route Eksisting / Target | `penyewa` | `petugas` | `admin` | Catatan / Fase |
|---|---|---|---|---|---|
| GET | `/` atau `/admin` (Dashboard / Peta Lokasi Penyewa) | **403** | Ya (terbatas) | Ya | Phase 1 blok penyewa; Phase 2 ganti ke Peta Lokasi Penyewa |
| GET | `/lokasi` / `/admin/lokasi` & `GET /api/admin/locations` | **403** | Terbatas/izin eksplisit + audit | Ya + audit | Phase 2–3 (`Cache-Control: private, no-store`) |
| GET | `/penyewa`, `POST /api/renters`, `/check`, `/{id}/approve` | **403** | Ya (operasional/verifikasi) | Ya | Phase 1–3 |
| POST | `/api/renters/{id}/blacklist` | **403** | **403** (atau izin khusus) | Ya (re-auth + audit) | Phase 1 & 3 |
| GET | `/api/admin/renters/{id}/documents` | **403** | Hanya jika berizin + audit | Ya + audit | Phase 3 |
| GET | `/api/admin/documents/{id}/content` | **403** | Hanya jika berizin + re-auth + audit | Ya + re-auth + audit | Phase 3 (`Cache-Control: no-store`) |
| PATCH | `/api/admin/renters/{id}/home-location` | **403** | Hanya jika berizin + alasan + audit | Ya + alasan + audit | Phase 2–3 |
| GET/POST/PUT/DELETE | `/armada`, `/api/units*` | **403** | Lihat/operasional | Penuh | Phase 1 & 4 (hapus ketergantungan device GPS di UI) |
| GET/POST | `/sewa`, `/ketersediaan`, `/api/rentals*`, `/api/availability` | **403** | Ya | Ya | Phase 1 & 4 (aktivasi & pengembalian non-GPS) |
| GET/POST | `/insiden`, `/api/alerts*` | **403** | Ya | Ya | Phase 1 & 4 (ubah jadi insiden operasional non-GPS) |
| GET | `/tentang` | **403** (atau publik terpisah) | Ya | Ya | Phase 5: update copy jujur tanpa klaim GPS |

### 9.4 Route Legacy GPS / Telematics & Rekap Keuangan (Dinonaktifkan di Production)

| Method | Route | Status Target |
|---|---|---|
| GET/POST | `/ingest/osmand` | **404 di production** (hanya aktif jika dev/demo flag eksplisit) — Phase 5 |
| POST | `/ingest/commands/{id}/ack` | **404 di production** — Phase 5 |
| GET | `/api/live` | **404 di production** (atau hanya dev/demo dengan banner simulasi) — Phase 2/5 |
| POST | `/api/units/{id}/engine`, `GET /api/commands/{id}` | **404 di production** (hapus remote engine cut) — Phase 4/5 |
| GET | `/replay`, `GET /api/units/{id}/track` | **404 di production** (hapus replay rute) — Phase 4/5 |
| GET | `/rekap`, `GET /api/rekap` | **Dihapus/404** (laporan keuangan di luar scope produk) — Phase 4 |
| GET/POST | `/demo`, `/api/demo/*` | **404 di production** (`DEMO_MODE=false` default); hanya dev lokal + banner simulasi — Phase 5 |
| GET | `/_ui` | Sudah 404 di prod; tetap dev-only |

---

## 10. Inventaris Lengkap Dependensi GPS, Telematics, Data Sintetis, dan Keuangan

### 10.1 Backend PHP (`src/` & `bin/`)

- **Ingest & Parser GPS**: `src/Controllers/IngestController.php`, `src/Ingest/Ingestor.php`, `src/Ingest/IngestResult.php`, `src/Ingest/UnknownDevice.php`, `src/Domain/Ingest/{OsmandParser,Outlier,Packet,InvalidPacket}.php`, `src/Repo/DeviceRepo.php`, `src/Repo/PositionRepo.php`, `src/Repo/UnitLiveRepo.php`.
- **Peta Live, Replay, Remote Engine**: `src/Controllers/ApiLiveController.php`, `src/Controllers/ReplayController.php`, `src/Controllers/EngineController.php`, `src/Repo/CommandRepo.php`, `src/Rules/Engine.php`.
- **Mesin Aturan GPS**: `src/Rules/{BatteryCut,Geofence,LiveState,Overspeed,PacketRules,SignalLost,TheftPattern}.php`, `src/Domain/{Geo,Places}.php`, `src/Worker/Worker.php` (hanya `overdue` dan eskalasi operasional yang dipertahankan; `signal_lost`, `theft_suspect`, `movingAway`, `positions` live state GPS harus dinonaktifkan di prod).
- **Simulator & Demo**: `bin/simulator.php`, `bin/fetch-geo.php`, `src/Sim/{Bike,HttpTransport,Route,RouteLoader,Scenarios,Simulator,Transport}.php`, `src/Controllers/DemoController.php`, `data/geo/*.geojson`.
- **Ketergantungan GPS di Modul Operasional Inti**:
  - `src/Http/Page.php`: `NAV` (Peta Live, Rekap), `PROBLEM_STATES` (`luar_zona`, `ngebut`, `sinyal_hilang`, `mesin_mati_paksa`), query `unit_live` untuk topbar summary.
  - `src/Controllers/PageController.php`: `mapBoot()` (zones, `feePerHour`, `overspeedKmh`, `signalLostSec`), `home()` (`Peta Live`), `about()` (menghitung `positions`, menyebut simulator/Traccar).
  - `src/Controllers/ArmadaController.php` & `src/Repo/UnitRepo.php`: pairing `device_id`/`devices`, insert `unit_live`.
  - `src/Controllers/RentalController.php` & `src/Repo/RentalRepo.php`: wajib `zone_id` saat create, update `unit_live` saat activate, `estimate()` menghitung `zone_fee` dari `zone_minutes`/`out_since`.
  - `src/Rental/Returns.php` & `src/Rules/RiskScore.php` & `src/Domain/RiskLabels.php` & `src/Domain/Fees.php`: `outsideMinutes()`, `zoneEvents()`, `Fees::zone()`, poin risiko otomatis `luar_zona`, `ngebut`, `sinyal_hilang`, `aki_dicabut`, `curiga_dicuri`, `mesin_dimatikan`.
  - `src/Controllers/ApiAlertController.php`: daftar tipe alert GPS (`geofence_*`, `overspeed`, `signal_*`, `battery_cut`, `theft_suspect`, `engine_*`), teks WA yang menyebut zona/GPS/kecepatan, `WA_DEMO`.
- **Rekap Keuangan**: `src/Controllers/RekapController.php`, `templates/pages/rekap.php`.

### 10.2 Templates & Frontend JS (`templates/`, `public/assets/js/`)

- **Templates**: `templates/layout.php` (topbar summary `bermasalah` dari GPS), `templates/pages/home.php` (Peta Live armada bergerak/parkir), `templates/pages/armada.php` (kolom Perangkat & Sinyal terakhir, teks OsmAnd/Traccar), `templates/pages/insiden.php` (ikon GPS & `data-replay`), `templates/pages/sewa.php` (pilihan zona sewa & biaya luar zona R4), `templates/pages/replay.php`, `templates/pages/rekap.php`, `templates/pages/demo.php`, `templates/pages/tentang.php`, `templates/pages/login.php` ("memantau armada rental").
- **JavaScript**: `public/assets/js/{live,live-actions,map,fleet,detail,ticker,replay,replay-page,demo,demo-run}.js`, `insiden.js` (import `replay.js`), `sewa.js` (label risiko GPS), `app.js` (konstanta `STATE` GPS).
- **Konfirmasi Geolocation**: Saat ini belum ada pemanggilan `watchPosition()` maupun `getCurrentPosition()` di seluruh codebase.

### 10.3 Infrastruktur & Tabel Legacy

- `compose.yaml` (service `simulator` masih aktif di produksi), `.env.example` (`DEMO_MODE=true`, variabel GPS/simulator).
- Tabel database legacy (pertahankan non-destruktif, jangan di-DROP pada tahap awal): `positions`, `unit_live`, `commands`, `devices`, `sim_control`, `zones`, serta baris tipe GPS lama di `alerts`.

---

## 11. Audit PII pada Seed, Fixture, dan Test

Hasil pemeriksaan pada `src/Support/Seeder.php`, `bin/seed.php`, `tests/Unit/*`, `tests/Integration/*`:
- **Konfirmasi**: Tidak ditemukan data pribadi nyata pelanggan.
- Seluruh email memakai domain fiktif `@motoguard.test`.
- Seluruh nama penyewa di `Seeder::RENTERS` (`PNY-001`..`PNY-006`) adalah nama fiktif generik, NIK dibangkitkan secara sintetis lewat `Seeder::syntheticNik()` (`3273...0001`..`0006`) dan disimpan hanya sebagai HMAC + masked, nomor HP memakai pola berurutan fiktif (`081221340001`..`082116780005`), dan plat motor adalah plat fiktif.
- Catatan untuk Phase 3: Saat kolom plaintext `renters.name`, `birth_date`, `gender` dipindahkan ke `renter_private_data` terenkripsi, `Seeder` juga harus menulis ke payload terenkripsi dan tidak bergantung pada plaintext legacy.

---

## 12. Rencana File yang Akan Dibuat / Diubah (Ringkasan per Fase)

### Phase 1 — Role dan Portal Penyewa
- **Migration baru**: `migrations/006_customer_portal_roles.sql` (`users.role` tambah `'penyewa'`, kolom `users.renter_id` unique + FK ke `renters(id)`, kolom status/review metadata jika diperlukan).
- **Src baru/ubah**:
  - `src/Auth/Auth.php` (role middleware `requireRole(...)`, pemisahan session user + `renter_id`).
  - `src/App.php` (terapkan role middleware pada semua route admin/petugas; daftarkan route `/register`, `/customer`, `/api/customer/*`).
  - `src/Controllers/AuthController.php` (redirect pasca-login berdasarkan role).
  - `src/Controllers/CustomerAuthController.php` & `src/Controllers/CustomerPortalController.php` (registrasi transaksi atomic, profil, status verifikasi, katalog motor, pengajuan & riwayat sewa milik sendiri).
  - `src/Http/Page.php` & `templates/layout_customer.php` (layout terpisah tanpa kontrol/sidebar admin).
  - `templates/pages/register.php`, `templates/pages/customer/*.php`, `public/assets/js/customer.js`.
- **Tests baru**: `tests/Integration/RoleIsolationTest.php`, `tests/Integration/CustomerPortalTest.php` (IDOR, tampering `renter_id`, akses silang penyewa A vs B, akses penyewa ke seluruh route admin).

### Phase 2 — Lokasi Pendaftaran dan Titik Rumah
- **Migration baru**: `migrations/007_locations_and_consents.sql` (`renter_locations`, `consent_records`, `audit_logs`, `branch_settings` atau konfigurasi lokasi cabang).
- **Src baru/ubah**: `src/Security/Crypto.php` (AES-256-GCM + AAD, fail-closed), `src/Repo/{LocationRepo,ConsentRepo,AuditRepo}.php`, `src/Controllers/{CustomerLocationController,AdminLocationController}.php`, `src/Http/Kernel.php` (`Permissions-Policy` selektif), `templates/pages/lokasi.php`, `public/assets/js/{customer-location,admin-location}.js`.
- **Tests baru**: `tests/Unit/CryptoTest.php`, `tests/Integration/LocationPrivacyTest.php`.

### Phase 3 — Dokumen Privat, Enkripsi PII, MFA/Re-Auth, dan Backup `age`
- **Migration baru**: `migrations/008_private_data_and_documents.sql` (`renter_private_data`, `renter_documents`, kolom MFA admin / `user_mfa`, nullable legacy columns setelah backfill).
- **Infra & Scripts**: `Dockerfile` (tambah `ext-gd`), `composer.json` (`ext-openssl`, `ext-fileinfo`, `ext-gd`, library TOTP), `compose.yaml` (private volume `/var/lib/motoguard/private`), `scripts/backup.sh` & `scripts/restore-drill.sh` (enkripsi `age`, `umask 077`, tanpa dump plaintext), `bin/backfill-private-data.php` (idempotent, dry-run, fail-closed).
- **Src baru/ubah**: `src/Security/{DocumentStorage,ImageSanitizer,Totp,ReAuth}.php`, `src/Repo/{RenterPrivateDataRepo,DocumentRepo}.php`, `src/Controllers/{CustomerDocumentController,AdminDocumentController,MfaController}.php`, `src/Http/Request.php` (support `$_FILES`), `src/Http/Session/PhpSession.php` (idle & absolute timeout per role), `src/Support/Log.php` (redaction PII).
- **Tests baru**: `tests/Integration/{DocumentSecurityTest,PrivateDataBackfillTest,SessionSecurityTest,AuditLogTest}.php`.

### Phase 4 — Revisi Alur Rental, Armada, Insiden Non-GPS, dan Hapus Rekap Keuangan
- **Migration baru**: `migrations/009_operational_rentals_and_incidents.sql` (kolom alasan biaya tambahan manual / aktor, tipe insiden operasional non-GPS, catatan kondisi pengembalian).
- **Src & Templates ubah**: `src/Controllers/{RentalController,ArmadaController,ApiAlertController}.php`, `src/Rental/Returns.php`, `src/Rules/RiskScore.php`, `src/Worker/Worker.php`, `src/Http/Page.php`, `src/App.php` (hapus `/rekap`, `/api/rekap`, `/replay`, `/api/units/{id}/engine`), `templates/pages/{armada,sewa,insiden,penyewa}.php`, `public/assets/js/{sewa,insiden,penyewa}.js`.
- **Tests ubah/baru**: update test terkait & tambah `tests/Integration/OperationalFlowTest.php`.

### Phase 5 — Pemisahan Demo/Prod, Hardening, dan Pembaruan Dokumentasi
- **Infra & Routing**: `compose.yaml` (hapus `simulator` dari produksi, `DEMO_MODE=false`), `compose.dev.yaml` (simulator + `DEMO_MODE=true` khusus dev), `.env.example` (kunci enkripsi kosong, `DEMO_MODE=false`), `src/App.php` (guard `/ingest/*`, `/api/live`, `/demo*` agar 404 di prod).
- **Dokumentasi**: perbarui `README.md`, `docs/PRODUCT.md`, `docs/ARCH.md`, `docs/DECISIONS.md`, `docs/PROGRESS.md`, `docs/DEPLOY.md`, `templates/pages/tentang.php`.


---

## 13. Status Penyelesaian Implementasi (Phase 1 – Phase 5 — 2026-12-14)

Seluruh fase implementasi dari Phase 1 hingga Phase 5 telah diselesaikan dan diverifikasi pada image pengujian `motoguard-app:dev-test` terhadap basis data uji `motoguard_test`:
- Migrasi inkremental `006` s.d. `009` berjalan bersih tanpa mengubah migrasi `001`–`005` atau menghapus tabel legacy.
- Seluruh kontrol keamanan wajib (RBAC default-deny, anti-IDOR, lokasi one-shot + titik rumah terenkripsi, dokumen privat luar webroot + re-encode GD, enkripsi PII + CLI backfill, MFA TOTP + recovery codes, re-authentication, session idle/absolute timeout, logger anti-PII, backup `age` + restore drill, dan 404 fail-closed untuk telematics/demo/rekap pada produksi) telah diimplementasikan dan diuji secara otomatis.
