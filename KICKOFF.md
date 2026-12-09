# Cara memulai dengan Claude Code

1. Ekstrak paket ke folder kosong `motoguard/`. Perlu: Docker Desktop/Engine + Compose, Git. (PHP & Composer **tidak** perlu di laptop; semua jalan di container.)
2. Buka terminal di folder itu → `claude`. Pakai model **Sonnet** (`/model sonnet`) untuk hemat kuota; Opus hanya kalau ada bug yang macet.
3. Izin perintah umum sudah ada di `.claude/settings.json`, jadi jarang ada prompt konfirmasi.
4. Tempel **Prompt pertama**. Claude Code mengerjakan **satu sprint lalu berhenti**.
5. Setelah berhenti: ketik `/clear`, lalu tempel **Prompt lanjutkan**. Ulangi sampai S5. (Sesi baru = konteks kecil = token jauh lebih hemat.)

## Prompt pertama
```
Baca CLAUDE.md dan docs/PROGRESS.md, lalu kerjakan sprint aktif sesuai aturan di CLAUDE.md (otonom, 1 task 1 commit, verifikasi AC). Untuk dev lokal buat .env dari .env.example dengan nilai dev acak, APP_ENV=dev, APP_URL=http://localhost:8080. Berhenti setelah sprint selesai.
```

## Prompt lanjutkan
```
Baca CLAUDE.md dan docs/PROGRESS.md, lanjutkan sprint aktif dari task pertama yang belum dicentang. Berhenti setelah sprint selesai.
```

## Kalau limit tetap cepat habis
- Pastikan tiap sprint dimulai dari `/clear`.
- Pecah lagi: "kerjakan S2-01 sampai S2-03 saja lalu berhenti".
- Jangan menempel log panjang ke chat; minta Claude membaca `docker compose logs --tail=50`.

## Setelah selesai
- Lokal: `docker compose -f compose.yaml -f compose.dev.yaml up -d --build` → http://localhost:8080 (login: admin dari seed, password `DEMO_PASSWORD`).
- Online: `docs/DEPLOY.md`.
