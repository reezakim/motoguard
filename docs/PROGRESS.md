# PROGRESS
Sprint aktif: **S1** · Task berikut: **S1-02**
(Perbarui 2 baris di atas setiap selesai task. Centang task di file sprint-nya, bukan di sini.)

## Ringkasan per sprint (≤8 baris per sprint: jadi, ditunda, cara coba)
### S0 — Fondasi (selesai 2026-12-09)
- Jadi: composer (PHPUnit 12, PHPStan lvl 6, CS-Fixer), image PHP 8.5 + Apache, entrypoint migrate + seed (DEMO_MODE), kernel HTTP (router, error JSON/HTML, CSP), migrasi 001 (14 tabel), auth sesi+CSRF+rate limit, seed sintetis, `/api/live` dasar.
- Test: 35 lulus (`composer test`), lint bersih, `scripts/smoke.sh` hijau.
- Coba: `docker compose -f compose.yaml -f compose.dev.yaml up -d --build` → http://localhost:8080, login `admin@motoguard.test` / `DEMO_PASSWORD` dari .env.
- Smoke tidak membaca .env: membuat user sementara (sandi acak) lalu menghapusnya.
- Placeholder: `bin/worker.php` & `bin/simulator.php` idle (S1/S4); halaman `/` sementara (S2). `/api/live` belum filter "hanya berubah" (S1-06).
- Font IBM Plex belum di-vendor (fallback system-ui) → S2.

## Blocker
_tidak ada_
