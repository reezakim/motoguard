# PROGRESS
Sprint aktif: **S5** · Task berikut: **S5-01**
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

## Blocker
_tidak ada_

## Keputusan otonom S2–S5 (1 baris per keputusan)
- Ikon: sprite Tabler di-inline di layout (bukan `<use href="file.svg#">` eksternal) — stroke ikut CSS `.icon`, tanpa masalah lintas-dokumen.
- Navigasi: label teks tampil ≥1260 px (laptop 1366 muat), di bawahnya ikon saja + `title`.
- Pindah stack prod↔dev memakai image tag yang sama → wajib `up -d --build -V` agar vendor dev (PHPUnit dll) kembali.
- Tile CARTO kini wajib API key (tile bertanda "API KEY REQUIRED") → default OSM standar diredam CSS (grayscale); `MAP_TILE_URL` opsional untuk CARTO ber-key; CSP mengikuti host tile.
- /api/live `alerts` = daftar alert terbuka (bukan "baru sejak since"); klien membandingkan id → alert baru muncul, yang di-ack hilang.
- S3: R1 gagal → penyewa tidak disimpan; R3 cocok blacklist → disimpan `ditolak`; sewa aktif yang telat memblok ketersediaan sampai dikembalikan; serah terima ≤ 2 jam lebih awal gratis; denda telat dibulatkan per Rp 100 (detail di DECISIONS.md).
- S4: alert info langsung ter-ack; eskalasi menaikkan severity 1 tingkat + log alert_actions; replay insiden −20/+10 mnt; nomor WA demo dari `WA_DEMO_NUMBER`.
