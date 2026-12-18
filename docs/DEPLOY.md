# DEPLOY — VPS + Cloudflare Tunnel

Alur produksi: browser → Cloudflare (HTTPS, cache dinonaktifkan untuk `/api/*`) → `cloudflared` → `http://app:80` (jaringan internal Docker; tidak ada port 80/443/3306 yang dibuka ke internet).

## 1. Persiapan Environment (`.env`, permission `600`)

```bash
cp .env.example .env
chmod 600 .env
```

Isi seluruh rahasia unik (jangan pernah commit `.env` ke Git):

- `APP_URL=https://motoguard.sangkat.web.id` (wajib HTTPS agar cookie `Secure`, HSTS, dan Browser Geolocation one-shot berjalan).
- `APP_KEY=$(openssl rand -hex 32)` — kunci HMAC NIK/HP/nama (jangan diubah setelah ada data).
- `DATA_ENCRYPTION_KEY=$(openssl rand -hex 32)` — kunci AES-256-GCM data privat, lokasi, dan secret MFA.
- `DOCUMENT_ENCRYPTION_KEY=$(openssl rand -hex 32)` — kunci AES-256-GCM dokumen KTP/SIM/selfie.
- `PRIVATE_STORAGE_DIR=/var/lib/motoguard/private` — dipetakan ke Docker volume `private_uploads` di luar webroot `public/`.
- `DB_PASS=$(openssl rand -hex 24)` dan `MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)`.
- `BACKUP_AGE_RECIPIENT=age1...` — buat pasangan kunci dengan `age-keygen -o offline-backup-key.txt`, masukkan public key `age1...` ke `.env`, lalu simpan berkas private key **secara offline terpisah dari VPS dan media backup**.
- `TUNNEL_TOKEN=<token Cloudflare Tunnel>`.
- `DEMO_MODE=false` dan `DEMO_SIM=false` (juga dipaksa `false` oleh `compose.yaml`).
- `GPS_TRACKING=true` (default) membuka `/ingest/osmand` untuk HP penyewa; `false` mematikan pelacakan.
- `APP_URL=https://<domain>` harus benar: dipakai sebagai Server URL di petunjuk Traccar Client.
- Cloudflare: jangan pasang challenge/WAF interaktif pada `/ingest/osmand`; aplikasi di HP tidak bisa menyelesaikannya.

## 2. Pengaturan Cloudflare Cache

Buat **Cache Rule** di Cloudflare untuk hostname MotoGuard:
- Bypass cache untuk `/api/*`, `/lokasi`, `/admin/*`, `/penyewa`, `/sewa`, `/login`, `/mfa/*`.
- Respons API lokasi dan dokumen juga mengirim `Cache-Control: private, no-store` dan `Pragma: no-cache`.

## 3. Build, Migrasi & Backfill Data Privat

```bash
# Sebelum deploy: tandai image yang sedang jalan (jalan pulang) dan backup (bagian 5).
docker tag motoguard-app:latest motoguard-app:pra-$(date +%Y%m%d)
scripts/backup.sh

docker compose -f compose.yaml up -d --build
# Migrasi 001..013 dijalankan otomatis oleh entrypoint saat RUN_MIGRATIONS=true.
# Jalan pulang: kembalikan tag image (docker tag motoguard-app:pra-<tanggal> motoguard-app:latest) lalu
# `docker compose -f compose.yaml up -d`. Migrasi hanya menambah kolom/tabel, jadi image lama tetap jalan di skema baru.

# Jika ada data penyewa legacy dari versi sebelum Phase 3:
# 1) Wajib dry-run terlebih dahulu:
docker compose -f compose.yaml exec app php bin/backfill-private-data.php --dry-run --clear-legacy
# 2) Jalankan enkripsi + verifikasi dekripsi + kosongkan kolom plaintext legacy:
docker compose -f compose.yaml exec app php bin/backfill-private-data.php --batch=100 --clear-legacy
```

## 4. Aktivasi MFA Admin

Setiap akun `admin` wajib mengaktifkan MFA TOTP:
1. Login sebagai admin lalu panggil `POST /api/admin/mfa/setup` untuk memperoleh `provisioning_uri` TOTP.
2. Konfirmasi dengan kode 6 digit pertama melalui `POST /api/admin/mfa/confirm` dan simpan 8 recovery codes sekali pakai di tempat aman.

## 5. Backup Terenkripsi (`age`) & Restore Drill

Biner `age` sudah terpasang di dalam image aplikasi (atau dapat dipasang di host via `apt install age`).

```bash
# Backup harian (umask 077, streaming langsung ke .age tanpa file plaintext di disk):
export BACKUP_AGE_RECIPIENT="age1..."
scripts/backup.sh

# Restore drill ke database sementara (tidak menyentuh DB produksi):
AGE_IDENTITY_FILE=/path/offline-backup-key.txt \
  scripts/restore-drill.sh backups/motoguard-db-<stamp>.sql.gz.age backups/motoguard-docs-<stamp>.tar.gz.age
```

## 6. Verifikasi Pasca-Deploy

```bash
COMPOSE_FILES="-f compose.yaml" scripts/smoke.sh https://motoguard.<domain>
```

Pastikan:
- `docker compose -f compose.yaml ps` hanya menjalankan `db`, `app`, `worker`, `cloudflared` (tidak ada `simulator`).
- Dengan `GPS_TRACKING=true`, `/ingest/osmand` menerima paket hanya dari HP yang terikat ke sewa aktif (ID tak dikenal atau sewa selesai → `404`). Dengan `GPS_TRACKING=false`, `/ingest/osmand`, `/api/live`, dan `/replay` mengembalikan `404`.
- `/demo`, `/rekap`, `/register`, dan kontrol mesin jarak jauh selalu `404`.
- Buka satu sewa dengan "Lacak HP penyewa": Server URL di panel harus berupa domain publik yang benar (diambil dari `APP_URL`).
- Volume `private_uploads` memiliki permission `700` milik `www-data` dan tidak dapat diakses dari URL publik.

## 7. Kunci enkripsi: simpan, rotasi, risiko kehilangan

Tiga kunci hanya ada di `.env` server (`chmod 600`, tidak di Git, tidak di image, tidak di backup):

| Kunci | Melindungi | Bisa dirotasi? |
|---|---|---|
| `APP_KEY` | HMAC NIK/KK/HP/nama (pencarian NIK ganda) | Tidak otomatis. Tidak ber-versi. |
| `DATA_ENCRYPTION_KEY` | identitas privat (NIK, KK, alamat KTP), lokasi, secret MFA | Ya, per baris (kolom `key_version`). |
| `DOCUMENT_ENCRYPTION_KEY` | lampiran KTP/SIM/foto di `private_uploads` | Ya, per berkas (`key_version`). |

**Kehilangan kunci = data tidak bisa dibuka, tanpa jalan pulih.** Backup `age` (DB dan dokumen) tidak berisi kunci ini, jadi restore tanpa kunci hanya menghasilkan data terenkripsi. Simpan salinan ketiga kunci secara offline (pengelola sandi atau kertas di tempat aman), terpisah dari backup. Setelah mengganti kunci, uji dengan membuka satu NIK dan satu lampiran lewat UI.

**Rotasi `DATA_ENCRYPTION_KEY` / `DOCUMENT_ENCRYPTION_KEY`** (manual; belum ada skrip enkripsi ulang massal):
1. Backup dulu (bagian 5) dan pastikan salinan offline kunci lama ada.
2. Buat kunci baru: `openssl rand -hex 32`, tambahkan di `.env` sebagai `DATA_ENCRYPTION_KEY_V2` (atau `DOCUMENT_ENCRYPTION_KEY_V2`). **Jangan hapus kunci lama.**
3. Naikkan `CURRENT_KEY_VERSION` ke 2 di repo terkait (`RenterPrivateDataRepo`, `LocationRepo`, penyimpanan dokumen, `MfaService`), deploy. Data baru memakai V2; baris lama tetap terbaca dengan V1 lewat `key_version`.
4. Kunci V1 baru boleh dibuang setelah semua baris dienkripsi ulang ke V2. Selama itu belum dilakukan, V1 wajib tetap ada.

**`APP_KEY`:** jangan diganti setelah ada data. Penggantian membuat HMAC lama tidak cocok sehingga NIK ganda lolos dan pencarian nama gagal, sampai seluruh HMAC dihitung ulang dari data terdekripsi. Ganti hanya bila bocor, dan tulis skrip hitung-ulang lebih dulu.

**Bila kunci diduga bocor:** rotasi seperti di atas, lalu minta semua petugas keluar-masuk (sesi lama tetap sah sampai habis) dan periksa audit log (`audit_logs`) untuk reveal NIK/dokumen yang tidak dikenal.
