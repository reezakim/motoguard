# DEPLOY — VPS + Cloudflare Tunnel (tanpa Nginx, tanpa port terbuka)

## Sekali saja
1. VPS Linux dengan Docker Engine + Compose plugin. Firewall: hanya SSH masuk; port 80/443 **tidak perlu** dibuka.
2. Cloudflare Zero Trust → Networks → Tunnels → Create (cloudflared) → salin **token**.
3. Di tunnel → Public Hostname: `motoguard.<domain>` → Service `http://app:80`.
4. Di VPS: `git clone <repo> motoguard && cd motoguard && cp .env.example .env`, isi semua nilai (`openssl rand -hex 32` untuk APP_KEY, `-hex 24` untuk password DB), `APP_URL=https://motoguard.<domain>`, `TUNNEL_TOKEN=...`.

## Jalankan / update
```
docker compose up -d --build
docker compose exec app php bin/seed.php        # hanya pertama kali / demo
docker compose ps && docker compose logs -f --tail=50 app
```
Update: `git pull && docker compose up -d --build`.

## Operasional
- Backup: `scripts/backup.sh` (cron harian), restore: `gunzip -c file.sql.gz | docker compose exec -T db mysql -u root -p$MYSQL_ROOT_PASSWORD motoguard`.
- Matikan simulator saat pakai perangkat asli: `docker compose stop simulator`, set `DEMO_MODE=false`.
- Opsional: Cloudflare Access (email OTP) di depan hostname untuk membatasi siapa yang bisa membuka dashboard; **kecualikan path `/ingest/*`** agar perangkat tetap bisa mengirim.
