# DEPLOY — VPS + Cloudflare Tunnel (tanpa Nginx, tanpa port terbuka)

Alur: browser/perangkat → Cloudflare (HTTPS) → tunnel keluar dari container `cloudflared` → `http://app:80`.
VPS tidak membuka port 80/443; `cloudflared` yang menelepon keluar ke Cloudflare.

## Sekali saja
1. VPS Linux dengan Docker Engine + Compose plugin. Firewall: hanya SSH masuk; port 80/443 **tidak perlu** dibuka.
   Keluar: izinkan TCP/UDP 7844 (QUIC; jika UDP diblok, cloudflared otomatis pakai HTTP/2 di TCP 7844).
2. Domain sudah dikelola di Cloudflare (nameserver Cloudflare).
3. Cloudflare Zero Trust → Networks → Tunnels → **Create a tunnel** → tipe *Cloudflared* → beri nama `motoguard` → salin **token** (string panjang setelah `--token`). Abaikan perintah instal; container sudah disediakan.
4. Di tunnel → tab **Public Hostname** (di dashboard baru: *Published application routes*) → Add:
   - Subdomain `motoguard`, domain `<domain>`
   - Service: **HTTP** `app:80` (nama service compose, bukan localhost)
5. Di VPS: ekstrak paket ke `motoguard/`, `cd motoguard && cp .env.example .env`, isi:
   - `APP_ENV=prod`, `APP_URL=https://motoguard.<domain>` (https → cookie `Secure` + HSTS aktif)
   - `APP_KEY` = `openssl rand -hex 32`; `DB_PASS`, `MYSQL_ROOT_PASSWORD` = `openssl rand -hex 24`
   - `DEMO_PASSWORD` kuat; `TUNNEL_TOKEN=<token langkah 3>`
   - `TRUSTED_PROXY_CIDR=172.16.0.0/12` (jaringan Docker tempat cloudflared; dipakai mod_remoteip agar IP asli dari header `CF-Connecting-IP` terbaca — penting untuk rate limit login)
   - `chmod 600 .env`

## Jalankan / update
```
docker compose up -d --build
docker compose ps                         # app & cloudflared harus (healthy)
docker compose logs --tail=20 cloudflared # cari "Registered tunnel connection" (biasanya 4 koneksi)
COMPOSE_FILES="-f compose.yaml" scripts/smoke.sh https://motoguard.<domain>
```
Seed demo berjalan otomatis saat app start jika `DEMO_MODE=true` (idempoten).
Update: ganti file dengan versi baru lalu `docker compose up -d --build`.

## Pengaturan Cloudflare yang disarankan
- Mode SSL/TLS tidak berpengaruh untuk tunnel (koneksi tunnel sudah terenkripsi); biarkan default. *Always Use HTTPS* = on.
- Perangkat GPS/OsmAnd bukan browser: jika **Bot Fight Mode** / WAF memblokir, buat aturan *Skip* untuk path `/ingest/*`.
- Opsional: **Cloudflare Access** (email OTP) di depan hostname untuk membatasi siapa yang bisa membuka dashboard;
  buat aplikasi *Bypass* untuk `/ingest/*` dan `/healthz` agar perangkat & monitoring tetap bisa masuk.
- Caching: app mengirim `Cache-Control: no-store` untuk halaman/API; hanya `/assets/*` yang boleh di-cache.

## Demo sementara dari laptop (tanpa akun/domain) — quick tunnel
```
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml --profile quick up -d tunnel-quick
scripts/tunnel-url.sh        # → https://<acak>.trycloudflare.com
docker compose -f compose.yaml -f compose.dev.yaml --profile quick stop tunnel-quick   # tutup akses
```
URL berganti setiap container dibuat ulang dan **publik** selama berjalan: pakai `DEMO_PASSWORD` yang kuat.
Tunnel bernama di laptop (pakai `TUNNEL_TOKEN`): `... --profile tunnel up -d cloudflared`.

## Masalah umum
| Gejala | Penyebab / solusi |
|---|---|
| Error 1033 di browser | cloudflared tidak terhubung: cek `TUNNEL_TOKEN`, `docker compose logs cloudflared` |
| Error 502 | Service di Public Hostname salah; harus `http://app:80`, dan `app` harus healthy |
| cloudflared `unhealthy` / restart | Koneksi keluar 7844 diblok firewall VPS |
| Semua login dianggap dari IP yang sama | `TRUSTED_PROXY_CIDR` tidak mencakup subnet jaringan `edge` (`docker network inspect motoguard_edge`) |
| Login berhasil tapi langsung keluar lagi | `APP_URL` https tetapi diakses lewat http (cookie `Secure`) — buka via https |

## Operasional
- Backup: `scripts/backup.sh` (cron harian), restore: `gunzip -c file.sql.gz | docker compose exec -T db mysql -u root -p$MYSQL_ROOT_PASSWORD motoguard`.
- Matikan simulator saat pakai perangkat asli: `docker compose stop simulator`, set `DEMO_MODE=false`.
- Perangkat asli (OsmAnd/Traccar Client) mengirim ke `https://motoguard.<domain>/ingest/osmand`; device id harus terdaftar di Armada.
