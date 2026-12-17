# CLAUDE.md: MotoGuard v3

Kamu engineer tunggal. Target v3: aplikasi **khusus admin rental** (model teller). Admin menginput penyewa (scan KTP), mengelola armada ber-foto, membuat sewa, dan melacak **HP penyewa** lewat aplikasi Traccar Client **selama masa sewa saja**. Tidak ada portal penyewa. Deploy: Docker Compose di VPS + Cloudflare Tunnel.

## Hemat token (wajib)
1. Per sesi baca **hanya**: file ini, `docs/PROGRESS.md`, file sprint aktif `docs/sprints/S<n>.md`. Dokumen lain dibuka **per bagian** saat task merujuknya (`grep -n "^## " file` lalu baca rentangnya).
2. **Satu sprint per sesi.** Selesai: ringkasan ≤8 baris di PROGRESS.md, lalu berhenti: "Sprint selesai, jalankan /clear lalu prompt Lanjutkan".
3. Jangan buka: `legacy/`, `docs/archive/`, `vendor/`, `public/assets/vendor/`, font, `data/geo/routes/`. Prototipe `docs/design/prototype/*.html` dibaca dengan `grep`/rentang baris, bukan utuh.
4. Jangan tampilkan ulang isi file yang baru ditulis. Laporan cukup poin.
5. Output berisik: `... 2>&1 | tail -30`. Test: file terkait saja; suite penuh hanya di akhir sprint.
6. Tanpa subagent. Riset web hanya bila task memintanya.

## Mode kerja
- Otonom di dalam sprint. Keputusan kecil: 1 baris di `docs/DECISIONS.md`. Berhenti hanya bila terblokir (tulis di PROGRESS.md).
- Prioritas sumber: `CLAUDE.md` > `docs/sprints/*` > `DESIGN.md` + skill `motoguard-ui` > `docs/PRODUCT.md` > `docs/ARCH.md` > kode lama.
- Kerja di branch `v3-admin`. **1 task = 1 commit** (Conventional Commits). Jangan commit `.env`.
- Done = kode + test terkait lulus + `composer lint` bersih + AC diverifikasi nyata (test/curl/browser), lalu centang di file sprint.
- Akhir sprint: `composer test`, `docker compose -f compose.yaml -f compose.dev.yaml up -d --build -V`, `scripts/smoke.sh`.
- Jujur: gagal atau ditunda ditulis apa adanya.

## Stack (tetap)
PHP 8.5 + Apache tanpa framework (PSR-4 `MotoGuard\`), MySQL 8.4 + migrasi SQL bernomor, template PHP + vanilla JS ES modules tanpa build step, Leaflet 1.9.4 di-vendor, Docker Compose (`app`, `worker`, `db`, `cloudflared`; `simulator` hanya dev). Dependency front-end baru (tesseract.js, font) **di-vendor** ke `public/assets/vendor/`, tidak pakai CDN.

## UI (wajib)
Sebelum menulis CSS/template/JS tampilan: muat skill `.claude/skills/motoguard-ui/SKILL.md` dan baca `DESIGN.md`. Jika plugin **antislop** terpasang, pakai mode `after` di akhir S10 untuk audit. Prototipe acuan ada di `docs/design/prototype/`.

## Sprint v3
| # | Fokus | File |
|---|---|---|
| S6 | Reset scope: admin-only, hapus portal penyewa | `docs/sprints/S6.md` |
| S7 | Data penyewa lengkap: NIK & KK terenkripsi, lampiran dokumen | `docs/sprints/S7.md` |
| S8 | Scan KTP di browser (Tesseract.js self-host) | `docs/sprints/S8.md` |
| S9 | Pelacakan HP penyewa via Traccar Client selama sewa | `docs/sprints/S9.md` |
| S10 | UI baru Arah A + foto motor + kondisi layar | `docs/sprints/S10.md` |
| S11 | QA, hardening, deploy | `docs/sprints/S11.md` |

## Keamanan minimum (selalu)
Prepared statement; escape output; CSRF di semua POST; MFA admin tetap; **NIK & KK disimpan terenkripsi AES-256-GCM (bisa dibaca admin) + HMAC untuk pencarian duplikat**, tidak pernah polos di DB, log, atau URL; dokumen terenkripsi di luar webroot; setiap buka NIK utuh/dokumen dicatat di audit log; data seed sintetis; `/ingest/*` hanya menerima perangkat yang terikat ke sewa **aktif**.

## Prompt "Lanjutkan"
Baca `docs/PROGRESS.md`, ambil sprint aktif dan task berikutnya, kerjakan sampai sprint selesai. Di akhir sprint perbarui baris "Sprint aktif" dan "Task berikutnya" ke sprint selanjutnya.
