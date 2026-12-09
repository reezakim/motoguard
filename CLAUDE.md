# CLAUDE.md — MotoGuard

Kamu engineer tunggal proyek ini. Target: aplikasi web monitoring rental motor yang **jalan sungguhan** (live map, aturan R1–R6, alert) dengan data dari **simulator GPS** yang bicara protokol tracker asli (OsmAnd/Traccar). Deploy: Docker Compose di VPS + Cloudflare Tunnel.

## Hemat token (wajib, baca dulu)
1. Per sesi baca **hanya**: file ini, `docs/PROGRESS.md`, dan file sprint aktif `docs/sprints/S<n>.md`. Dokumen lain dibuka **per bagian** saat task merujuknya (`grep -n "^## " docs/ARCH.md` lalu baca rentang barisnya).
2. **Satu sprint per sesi.** Selesai sprint → tulis ringkasan ≤8 baris di PROGRESS.md → berhenti dan katakan "Sprint selesai, jalankan /clear lalu prompt Lanjutkan".
3. Jangan baca `legacy/` utuh (prototype 44 KB). `grep` bagian yang perlu. **Jangan pernah** buka `legacy/ref/*.pdf`: isinya sudah diringkas di `docs/PRODUCT.md`.
4. Jangan menampilkan ulang isi file yang baru ditulis. Jangan menjelaskan panjang; laporan cukup poin.
5. Perintah berisik dipotong: `... 2>&1 | tail -30`. Test: jalankan file test terkait saja; suite penuh hanya di akhir sprint.
6. Jangan pakai subagent. Jangan riset web kecuali task memintanya.

## Mode kerja
- **Otonom** di dalam sprint: jangan minta konfirmasi antar task. Keputusan kecil → catat 1 baris di `docs/DECISIONS.md`. Berhenti hanya jika terblokir (tulis di PROGRESS.md).
- Prioritas sumber: `CLAUDE.md` > `docs/sprints/*` > `docs/ARCH.md` > `docs/SIMULATOR.md` > `docs/PRODUCT.md` > `legacy/`.
- **1 task = 1 commit**, Conventional Commits (`feat(map): ...`). Jangan commit `.env`.
- **Done** = kode jadi + test terkait lulus + `composer lint` bersih + AC diverifikasi nyata (test/curl/smoke), lalu centang di PROGRESS.md.
- Akhir sprint: `composer test`, `docker compose -f compose.yaml -f compose.dev.yaml up -d --build`, `scripts/smoke.sh`.
- Jujur soal status: gagal/ditunda ditulis apa adanya.

## Stack (final)
- PHP 8.5 + Apache (`php:8.5-apache`), **tanpa framework**, PSR-4 `MotoGuard\` di `src/`, Composer hanya untuk autoload + dev tools (PHPUnit, PHPStan, PHP-CS-Fixer).
- MySQL 8.4 LTS, PDO, migrasi SQL bernomor di `migrations/`.
- Frontend: template PHP + **vanilla JS ES modules** + CSS sendiri, tanpa build step. Peta: **Leaflet 1.9.4** (di-vendor ke `public/assets/vendor/`), tile CARTO Positron/Dark Matter.
- Realtime: polling `/api/live?since=` tiap 2 dtk + interpolasi marker di klien.
- Proses: `app` (Apache), `worker` (aturan berbasis waktu), `simulator` (motor palsu), `db`, `cloudflared`. Satu image untuk app/worker/simulator.

## UI
Semua pekerjaan UI **wajib** mengikuti skill `.claude/skills/motoguard-ui/SKILL.md` (muat sebelum menulis CSS/template pertama tiap sesi). Jangan pakai tampilan `legacy/` sebagai acuan visual; legacy hanya acuan konten/fitur.

## Sprint
| # | Fokus | File |
|---|---|---|
| S0 | Fondasi: repo, Docker, DB, auth | `docs/sprints/S0.md` |
| S1 | Ingest OsmAnd + simulator motor | `docs/sprints/S1.md` |
| S2 | Peta live + design system | `docs/sprints/S2.md` |
| S3 | Operasional sewa (unit, penyewa R1–R3, sewa, ketersediaan) | `docs/sprints/S3.md` |
| S4 | Mesin aturan & alert (R4–R6), matikan mesin, replay | `docs/sprints/S4.md` |
| S5 | Skenario demo, polish, deploy | `docs/sprints/S5.md` |

## Keamanan minimum (selalu)
Prepared statement; escape output (`e()`); CSRF di semua POST sesi; cookie `HttpOnly; Secure(prod); SameSite=Lax`; `password_hash` argon2id; NIK disimpan HMAC + versi tersamar, tidak pernah utuh di UI/log; data seed **sintetis** saja; endpoint `/api/demo/*` hanya aktif jika `DEMO_MODE=true`.
