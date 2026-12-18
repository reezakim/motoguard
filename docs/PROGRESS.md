# PROGRESS
Sprint aktif: **semua sprint v3 selesai** · Task berikut: **S9-07** (uji HP sungguhan; setelah `APP_URL` prod diperbaiki) lalu merge `v3-admin` → `main` atas persetujuan pemilik
(Perbarui 2 baris di atas setiap selesai task. Centang task di file sprint-nya, bukan di sini.)

## Ringkasan per sprint (≤8 baris per sprint: jadi, ditunda, cara coba)
### S0 — Fondasi (selesai 2026-12-09)
- Jadi: composer (PHPUnit 12, PHPStan lvl 6, CS-Fixer), image PHP 8.5 + Apache, entrypoint migrate + seed (DEMO_MODE), kernel HTTP (router, error JSON/HTML, CSP), migrasi 001 (14 tabel), auth sesi+CSRF+rate limit, seed sintetis, `/api/live` dasar.
- Test: 35 lulus (`composer test`), lint bersih, `scripts/smoke.sh` hijau.
- Coba: `docker compose -f compose.yaml -f compose.dev.yaml up -d --build` → http://localhost:8080, login `admin@motoguard.test` / `DEMO_PASSWORD` dari .env.
- Smoke tidak membaca .env: membuat user sementara (sandi acak) lalu menghapusnya.
- Placeholder: `bin/worker.php` & `bin/simulator.php` idle (S1/S4); halaman `/` sementara (S2). `/api/live` belum filter "hanya berubah" (S1-06).
- Font IBM Plex belum di-vendor (fallback system-ui) → S2.

### S1 — Ingest + simulator (selesai 2026-12-09)
- Jadi: `Domain/Geo`, zona Bandung (Nominatim) + 7 rute OSRM di `data/geo/`, `/ingest/osmand` (query & JSON, validasi, rate limit 2/dtk, outlier terkonfirmasi), antrian perintah + ack, simulator 8 motor (skenario siap dipicu via `sim_control`), `/api/live?since=` delta.
- Test: 82 lulus, lint bersih, smoke hijau. AC nyata: 5 unit disewa bergerak 98–262 m/30 dtk, 0 outlier, `/api/live` ±6 ms.
- Coba: `docker compose -f compose.yaml -f compose.dev.yaml logs -f simulator` (ringkasan tiap menit); `curl "localhost:8080/ingest/osmand?id=sim-08&lat=-6.89&lon=107.61"`.
- Catatan: AC S1-01 "2,2 km" tidak cocok koordinat (2,5 km) → DECISIONS. Skenario `telat` butuh endpoint demo (S5). Penghubung antar rute = garis lurus.
- Belum: pruning `positions` (S4), mesin aturan/alert (S4), peta (S2).

### S2 — Peta live + design system (selesai 2026-12-09)
- Jadi: token + Plex self-host + sprite Tabler + komponen (`/_ui` dev), layout top bar/nav/jam WIB, peta Leaflet (OSM diredam; CARTO butuh key), marker SVG status+heading, interpolasi rAF, jejak 60 dtk, rail armada (filter/cari), panel detail, ticker + ack, strip kritis.
- Verifikasi Playwright 1366×768: 8 marker, console bersih; gerak marker maks 1 px/frame (tanpa loncat); alert tampil 0,42 dtk setelah dibuat.
- Coba: buka `/`, klik baris armada → peta terbang + panel detail.

### S3 — Operasional sewa (selesai 2026-12-09)
- Jadi: `/armada` CRUD + pasang perangkat; `/penyewa` daftar + verifikasi live R1–R3, loloskan cek manual (alasan wajib), blacklist; `/ketersediaan` + timeline 7 hari; `/sewa` buat/aktifkan/batal + estimasi; pengembalian (base, R4 dari alert, telat per Rp 100, risk_events R6, saran blacklist ≥ 50); `/rekap` periode + chart SVG.
- Verifikasi nyata: sewa diaktifkan via browser → simulator menggerakkan motor ≤ 1 dtk; pengembalian TRX-0023 → selesai, unit tersedia, skor 35→45; angka rekap = query manual (test).
- Test: 133 lulus, lint bersih, smoke hijau.
- Catatan: poin R6 + saran blacklist sudah ada (src/Rules/RiskScore.php); S4-07 tinggal melengkapi tampilan/tes.

### S4 — Aturan & alert (selesai 2026-12-09)
- Jadi: aturan per paket (keluar/kembali zona + R4 berjalan, ngebut 3 paket, aki dicabut, sinyal kembali), worker 5 dtk (sinyal hilang 60 dtk, telat, curiga dicuri, eskalasi 10 mnt, pruning), `/insiden` (filter, ack + catatan, eskalasi, log WA), matikan/hidupkan mesin (ketik plat), replay rute (warna kecepatan, titik kejadian, 1×/4×/16×), R6 lengkap.
- Verifikasi nyata: skenario ngebut → 1 alert; luar zona → alert "dekat Cimahi"; simulator mati 75 dtk → 5 alert sinyal hilang ±61 dtk lalu sinyal kembali; matikan mesin → perintah done 0,4 dtk, motor 0 km/j ±5 dtk; replay insiden menampilkan titik keluar.
- Test: 162 lulus, lint bersih, smoke hijau.
- Coba: panel unit → "Matikan mesin" / "Replay 30 mnt"; `/insiden` → pilih baris → peta mini + replay.

### S5 — Demo, polish, deploy (selesai 2026-12-10)
- Jadi: `/demo` + `/api/demo/*` (6 skenario, riwayat, reset) + Shift+1..6 di Peta Live; mode presentasi (≥ 18px, zoom ke unit disewa, tombol di top bar); `/tentang`; halaman error 503 rapi saat DB mati + simulator reconnect DB; QA desain/a11y (checklist di atas); APP_ENV=prod dipaksa di compose.yaml; `scripts/backup.sh`; README.
- Verifikasi nyata: alert skenario telat 3 dtk, ngebut 11 dtk, aki 43 dtk, sinyal kembali 2 dtk; **keluar zona 282 dtk** (jarak nyata, tidak dipalsukan, AC ≤ 60 dtk tidak terpenuhi). README diikuti dari salinan bersih (tanpa .git/.env/vendor) → smoke hijau, 171 test lulus. Prod lewat https://motoguard.nekahost.com: smoke hijau, 8 marker, 4 berpindah dalam 4 dtk.
- Test: 171 lulus, lint bersih. Belum: uji HP sungguhan (Traccar Client) — format JSON hanya diuji via test.

## QA desain S5-04 (2026-12-10, 1366×768, Playwright)
- [x] Tidak ada hex di luar tokens.css (grep kosong).
- [x] Tidak ada emoji di templates/public (grep kosong).
- [x] Tidak ada linear/radial-gradient, backdrop-filter, box-shadow berwarna.
- [x] Kontras teks ≥ 4.5:1: semua token teks pada paper/surface lolos; 3 pasangan di surface-sunk (4,35–4,41) diperbaiki dengan token `--surface-select` (≥ 4,63) untuk baris terpilih, notice, estimasi, kartu reset.
- [x] Status = teks + titik/ikon (pill, marker chevron, alert dengan ikon), tidak hanya warna.
- [x] Fokus keyboard terlihat: 40× Tab di /, /penyewa, /sewa, /insiden, /demo, semua punya cincin fokus.
- [x] 1366×768: peta 75% lebar; 10 halaman tanpa scroll horizontal; semua input berlabel, semua tombol/tautan punya nama.
- [x] Empty/loading/error: tabel kosong (.empty), skeleton rail & riwayat demo, "Menunggu sinyal pertama…", "Koneksi terputus", halaman 503 DB.
- [x] Screenshot /, /insiden, /penyewa dinilai terhadap tabel larangan: tidak ada temuan.

### S6: Reset scope admin-only (selesai 2026-12-17)
- Jadi: portal penyewa dihapus (`/register`, `/customer*`, `/api/customer/*`); hanya `admin`/`petugas` bisa masuk; logika unggah dokumen dipindah ke `DocumentIntake` (dipakai S7).
- Belum: tidak ada jalur unggah dokumen di UI sampai S7; kolom `customer_note` dan peran `penyewa` tetap ada di DB (tanpa migrasi penghapusan). Produksi belum di-deploy ulang.
- Coba (dev, tanpa mengganggu produksi): `COMPOSE_PROJECT_NAME=motoguard-dev docker compose -f compose.yaml -f compose.dev.yaml up -d --build -V`

### S7: Data penyewa ala teller (selesai 2026-12-17)
- Jadi: migrasi 011; NIK/KK/alamat KTP terenkripsi + HMAC; NIK ganda ditolak; badge "NIK perlu diisi ulang"; reveal NIK/KK teraudit (petugas wajib MFA ≤ 10 mnt); unggah/lihat/hapus lampiran (gambar tanpa EXIF, PDF).
- Test: 217 lulus, lint bersih, smoke hijau (project `motoguard-dev`); alur diuji di Chromium 1366 dan 390 px.
- Belum: pratinjau PDF di browser sungguhan; foto HP bisa tampil miring (orientasi EXIF dibuang); belum ada UI daftar MFA; produksi di-deploy 2026-12-17 (smoke hijau lewat domain; image lama `motoguard-app:pra-s7`).
- Coba: https://motoguard.sangkat.web.id/penyewa?baru=1 → simpan → Detail → "Tampilkan NIK/KK" dan "Unggah lampiran".

### S8: Scan KTP di browser (selesai 2026-12-17)
- Jadi: Tesseract.js 7 lokal (`scripts/vendor-tesseract.sh`), kamera/berkas → canvas → OCR → form dengan tanda "dari scan"/"Periksa", cek silang NIK, simpan foto sebagai lampiran (opsional), form dua kolom. Perbaikan lama: `home.js` error saat armada kosong.
- Test: 218 PHP + 7 `node --test tests/js/*.test.mjs` (Node via Docker) lulus, lint bersih, smoke hijau (`motoguard-dev`); Chromium: hanya menghubungi localhost, kamera palsu, simpan + lampiran, 390 px.
- Akurasi, 3 spesimen BUATAN (lurus, miring+bayangan, kecil+buram): NIK/nama/lahir/gender/kel/agama/pekerjaan 3/3; alamat, RT/RW, kecamatan 2/3 (gagal di yang buram). 3–5 dtk per scan.
- Belum: diuji dengan foto KTP asli dan kamera HP sungguhan (akurasi nyata kemungkinan lebih rendah); izin kamera ditolak diuji dengan stub; tempat lahir tidak disimpan.
- Produksi: di-deploy 2026-12-17 (smoke hijau, scan spesimen lewat domain 10 isian; image lama `motoguard-app:pra-s8`). Aset kini berversi di path (cache Cloudflare). Tes PHP menjadi 219.
- Coba (dev): http://localhost:8080/penyewa?baru=1 → "Scan KTP" atau unggah foto.

### S9: Lacak HP penyewa selama sewa (selesai 2026-12-17, kecuali S9-07)
- Jadi: `GPS_TRACKING`/`DEMO_SIM`, kontrol mesin dihapus, migrasi 012, perangkat per sewa + persetujuan, QR/instruksi/WA di detail sewa, berhenti saat kembali, alert baterai HP, retensi 30 hari.
- Test: 224 lulus, lint bersih, smoke hijau (`motoguard-dev`); Chromium: buat sewa → paket simulasi → peta → kembali → paket 404, console bersih.
- **Belum (S9-07):** uji Traccar Client di HP asli (butuh produksi di-deploy). QR Traccar belum diuji di HP. Produksi belum di-deploy; deploy berikutnya menyalakan GPS_TRACKING.
- Cara uji HP: deploy → Sewa → Buat sewa + centang "Lacak HP penyewa" → pasang Traccar Client sesuai panel → jalan 10 menit → Tandai kembali. Catat paket masuk, paket ditolak, alert.
- Catatan: teks alert lama tidak ikut dihapus oleh retensi; `/api/live` belum punya halaman pemakai (peta di S10).

### S10: UI Arah A, foto motor, kondisi layar (selesai 2026-12-18)
- Jadi: foto motor di Armada (migrasi 013, unggah ≤ 3 MB, WEBP 800/240 px di luar webroot, endpoint ber-auth ber-ETag, ikon + plat bila kosong); dashboard dengan "Perlu tindakan" per jenis (telat, keluar zona, sinyal hilang, baterai HP, NIK perlu diisi ulang), kartu berfoto + sisa waktu, filter Semua/Disewa/Tersedia/Bermasalah + cari di URL; detail sewa dengan peta mini "Posisi terakhir / Rute hari ini" dan dialog konfirmasi pengembalian; "Coba lagi" + skeleton untuk daftar yang dimuat JS; pesan jaringan berbahasa Indonesia.
- Test: 239 lulus, lint bersih, smoke hijau (`motoguard-dev`); Chromium 1366: armada, dashboard, form/detail penyewa, sewa (peta + rute 12 titik + dialog), gagal-muat lokasi/ketersediaan, console bersih. Cek grep skill (hex, emoji, gradien, `style=`) kosong.
- Belum: prototipe `docs/design/prototype/` tidak ada di repo, jadi "sesuai prototipe" dinilai terhadap DESIGN.md. Audit antislop mode `after` tidak jalan (server MCP gagal terhubung); hanya cek grep. Orientasi EXIF foto motor tidak dikoreksi. Produksi belum di-deploy ulang (migrasi 013 menyusul saat deploy).
- Coba (dev): http://localhost:8080/armada?edit=ID → "Foto motor"; `/` untuk dashboard.

### S11: QA, pengerasan, deploy (selesai 2026-12-18)
- Jadi: klik-tembus 20/20 langkah di 1366 dan 390 px (scan KTP → lampiran → sewa + lacak HP → posisi → kembali → ingest ditolak 404), pemeriksaan keamanan (0 NIK polos di DB/log/respons, CSRF, rate limit login 429, header), dokumen kunci + rotasi di DEPLOY.md bagian 7, backup + restore drill diuji, CSP tidak lagi duplikat.
- Test: 239 PHP + 7 JS lulus, lint bersih, smoke hijau (dev dan prod lewat https://motoguard.sangkat.web.id). Prod di-deploy: migrasi 012 + 013, image lama `motoguard-app:pra-s11`.
- Sisa risiko (S11.md): ingest tanpa batas per-IP untuk ID tak dikenal; ID perangkat di log akses selama sewa; hapus lunak dokumen menyisakan berkas terenkripsi; belum ada skrip enkripsi ulang untuk rotasi kunci.
- **Perlu tindakan pemilik:** (1) ganti `APP_URL` di `.env` prod ke `https://motoguard.sangkat.web.id` lalu `docker compose -f compose.yaml up -d` (kini masih nekahost.com, QR Traccar salah); (2) isi `BACKUP_AGE_RECIPIENT` dan pasang `age` di host sebelum cron backup; (3) uji HP sungguhan (S9-07) dan foto KTP asli; (4) setujui merge `v3-admin` → `main`.
- Belum: tabel Penyewa di 390 px tergulir di dalam kartu (kolom "Skor risiko" terpotong); skill `/security-review` gagal (repo tanpa `origin/HEAD`), diganti tinjauan manual.

### Pasca-S11: permintaan pemilik (2026-12-18)
- Jadi: teks login tanpa "portal penyewa"; halaman /akun + ganti kata sandi (sesi lain keluar); hapus penyewa oleh admin (hapus total atau anonimkan bila ada riwayat); form tidak mengulang "Data tidak valid". Migrasi 014.
- Test: RenterDeleteTest 4, AccountTest 4, tes terkait lulus, lint bersih; Chromium 1366/390: ganti sandi, hapus kedua mode, console bersih.
- QR Traccar dicek terhadap kode traccar-client: tautan https → Server URL = origin+path, `id`/`interval`/`accuracy` dari query. Format JSON Traccar Client 9 sudah diparse.
- NIK beda tanggal lahir → cek manual; halaman petunjuk bila alamat ingest dibuka di browser; titik HP sebelum pemasangan dibuang. Uji HP asli: 3 titik masuk (2 dari antrean sebelum pemasangan, sebelum aturan ini).
- Prod di-deploy 2026-12-18 12:14 dan 12:55 WIB: migrasi 014, smoke hijau lewat domain, image lama `motoguard-app:pra-akun`, backup `backups/motoguard-*-20261218-051353.*.age`.
- Alert sinyal hilang: satu per sewa (dibuka lagi + hitungan, ditutup otomatis saat sinyal kembali), QR Traccar pakai heartbeat 300 dtk. Peta Lokasi memuat posisi terakhir HP sewa aktif (chip "Posisi HP").
- Pilih banyak di Penyewa/Armada/Sewa/Insiden: hapus massal (ketik HAPUS; baris yang melanggar aturan dilewati dengan alasan), tandai insiden ditangani massal. Sewa non-aktif bisa dihapus (admin + konfirmasi ulang). Test: 257 PHP + 7 JS, lint bersih, Chromium 1366/390.

## Blocker
- `docs/design/prototype/` belum ada di repo (dibutuhkan S10).

## Keputusan otonom S2–S5 (1 baris per keputusan)
- Ikon: sprite Tabler di-inline di layout (bukan `<use href="file.svg#">` eksternal) — stroke ikut CSS `.icon`, tanpa masalah lintas-dokumen.
- Navigasi: label teks tampil ≥1260 px (laptop 1366 muat), di bawahnya ikon saja + `title`.
- Pindah stack prod↔dev memakai image tag yang sama → wajib `up -d --build -V` agar vendor dev (PHPUnit dll) kembali.
- Tile CARTO kini wajib API key (tile bertanda "API KEY REQUIRED") → default OSM standar diredam CSS (grayscale); `MAP_TILE_URL` opsional untuk CARTO ber-key; CSP mengikuti host tile.
- /api/live `alerts` = daftar alert terbuka (bukan "baru sejak since"); klien membandingkan id → alert baru muncul, yang di-ack hilang.
- S3: R1 gagal → penyewa tidak disimpan; R3 cocok blacklist → disimpan `ditolak`; sewa aktif yang telat memblok ketersediaan sampai dikembalikan; serah terima ≤ 2 jam lebih awal gratis; denda telat dibulatkan per Rp 100 (detail di DECISIONS.md).
- S4: alert info langsung ter-ack; eskalasi menaikkan severity 1 tingkat + log alert_actions; replay insiden −20/+10 mnt; nomor WA demo dari `WA_DEMO_NUMBER`.
- S5-01: skenario `luar_zona` butuh ±5 mnt (diukur 282 dtk, gas 55–65 km/j di bawah ambang ngebut) karena jarak nyata Pasteur → batas Cimahi ±4 km; AC "≤ 60 dtk" tidak dipaksakan dengan lompatan posisi palsu. Skenario lain: telat 3 dtk, ngebut 11 dtk, aki dicabut 43 dtk, sinyal kembali 2 dtk. Kartu /demo menampilkan perkiraan waktu.
- S5-01: pilih unit otomatis = unit disewa yang tidak hilang sinyal/mati mesin; untuk luar_zona & curi diambil yang terdekat ke Pasteur. Reset = ack semua alert terbuka, perintah hidupkan mesin, sewa telat diperpanjang 3 jam.
- S5-02: mode presentasi = ?present=1 atau tombol layar di top bar Peta Live; huruf min 18px (plat, ringkasan, jam), label nav disembunyikan, peta zoom ke unit disewa sekali di awal (ditunda 600 ms karena Leaflet membuang zoom di tengah animasi).
- S5-03: koneksi DB gagal → 503 + halaman error bergaya (pesan cara memperbaiki, tanpa detail teknis), JSON {code: DB_UNAVAILABLE}; simulator kini membuat ulang koneksi PDO setelah DB restart (sebelumnya macet "gone away" selamanya); /tentang berisi kejujuran data, R1–R6, atribusi.
- S5-05: compose.yaml memaksa APP_ENV=prod untuk app/worker/simulator (dev override = dev) agar .env lama tidak membocorkan detail error; scripts/backup.sh = mysqldump --single-transaction → gzip, dicek "Dump completed", rotasi 7 (diuji 9× → 7 file; restore ke DB sementara cocok 8 unit/26 sewa). Smoke prod dijalankan saat rebuild akhir.


---

### Revisi Produk MotoGuard (Phase 0 – Phase 5, selesai 2026-12-14)
- **Phase 0**: Ekstraksi spesifikasi ke `docs/antigravity/`, audit baseline lengkap, matriks route-role, inventaris dependensi GPS/keuangan.
- **Phase 1**: Migrasi `006_customer_portal_roles.sql`, RBAC default-deny (`admin`, `petugas` dengan permission granular, `penyewa`), portal penyewa terpisah (`/register`, `/customer`, `/customer/profil`, `/customer/katalog`, `/customer/riwayat`), ownership check & anti-IDOR.
- **Phase 2**: Migrasi `007_locations_consents_audit.sql`, AES-256-GCM `Crypto`, lokasi pendaftaran one-shot (`getCurrentPosition` + fallback `map_pin`), titik rumah/domisili terenkripsi, `consent_records`, `audit_logs`, dan Peta Lokasi Penyewa admin (`/lokasi`, `/api/admin/locations`).
- **Phase 3**: Migrasi `008_private_data_documents_mfa.sql`, `ext-gd` + `ImageSanitizer`, `DocumentStorage` luar webroot, `RenterPrivateDataRepo` + `bin/backfill-private-data.php`, MFA TOTP (`spomky-labs/otphp`) + recovery codes, re-authentication, idle & absolute session timeouts, redaksi PII logger, backup/restore terenkripsi `age` + restore drill lulus.
- **Phase 4**: Migrasi `009_operational_rentals_incidents.sql`, revisi operasional armada/sewa/serah terima/pengembalian non-GPS (biaya tambahan manual beralasan, kondisi motor, R6 berbasis bukti), insiden operasional manual, worker non-GPS, penghapusan `/rekap`.
- **Phase 5**: Hardening `compose.yaml` (hapus simulator produksi, `DEMO_MODE=false`, volume `private_uploads`), gating endpoint telematics/demo ke 404 di produksi (`ProductionHardeningTest`), pembaruan seluruh dokumen produk/arsitektur/deploy.

### UI Arah A (docs/DESIGN.md, 2026-12-17)
- Jadi: token + font self-host (Plus Jakarta Sans, Barlow Condensed), sidebar 240px (menu di < 800px), dashboard "Perlu tindakan" + kartu armada, pembersihan `style=` yang diblokir CSP, skill motoguard-ui diselaraskan.
- Belum: foto motor, peta mini, form dua kolom alat-bantu/data (menunggu S8/S10); sprint S6-S11 dari docs/CLAUDE.md belum ada filenya.
- S10-01 dan sebagian S10-03 sudah dikerjakan lebih awal (font, token, "Perlu tindakan", filter). Commit di branch `v3-admin`, tanpa push.
