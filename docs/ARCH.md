# ARCH — MotoGuard

## Struktur repo
```
public/            index.php (front controller), assets/{css,js,icons,fonts,vendor/leaflet}
src/               MotoGuard\  (PSR-4)
  Http/            Router, Request, Response, Session, Csrf, Middleware
  Controllers/     Page*, Api*, Ingest*
  Domain/          Geo (haversine, pointInPolygon, distanceToPolygon), Nik, Fees, Availability,
                   Rules/ (Geofence, Overspeed, SignalLost, Overdue, TheftPattern, RiskScore)
  Repo/            satu kelas per tabel, PDO murni
  Sim/             Simulator, Bike, RouteLoader, Scenario*
  Support/         Db, Env, Clock (bisa di-fake di test), Log
templates/         layout.php, partials/, pages/
bin/               migrate.php, seed.php, worker.php, simulator.php, fetch-geo.php, create-user.php
migrations/        001_init.sql, 002_...sql (berurutan, dicatat di tabel schema_migrations)
data/geo/          zone-bandung.geojson, routes/*.geojson (hasil fetch-geo, di-commit)
tests/             Unit/ (Domain murni), Integration/ (DB test + HTTP via router langsung)
docker/            apache.conf, entrypoint.sh
scripts/           smoke.sh, backup.sh
```
Aturan: **Domain/ murni** (tanpa PDO/HTTP, waktu lewat `Clock`) → mudah di-unit-test dan jadi bahan "algoritma" di laporan CT.

## Skema (MySQL 8.4, utf8mb4, InnoDB, waktu disimpan UTC `DATETIME(3)`, tampil WIB)
- `users` id, email uniq, name, password_hash, role enum(admin,petugas), created_at
- `login_attempts` ip, email, at (rate limit 5/15 mnt)
- `zones` id, name, kind enum(izin,terlarang), polygon JSON (GeoJSON Polygon), is_default
- `units` id, code uniq (MTR-001), plate uniq, model, daily_rate int, status enum, notes, created_at
- `devices` id varchar(64) PK (= OsmAnd `id`), unit_id uniq null, kind enum(sim,traccar,gt06), label, last_seen_at
- `renters` id, code uniq, name, nik_hmac uniq-ish(index), nik_masked, phone_hmac(index), phone_masked, gender, birth_date, sim_valid_until, verification enum, verification_note, risk_score int default 0, blacklisted bool, created_at
- `rentals` id, code uniq (TRX-2026-0001), unit_id, renter_id, zone_id, start_at, end_at, returned_at null, status enum, payment enum, daily_rate, base_fee, zone_fee, late_fee, total, created_by
- `positions` id bigint, device_id, unit_id, recorded_at, received_at, lat DECIMAL(9,6), lng DECIMAL(9,6), speed_kmh smallint, heading smallint, battery tinyint null, charging bool null, ignition bool null, accuracy_m smallint null, attrs JSON — INDEX(unit_id, recorded_at)
- `unit_live` unit_id PK, lat, lng, speed_kmh, heading, battery, ignition, recorded_at, in_zone bool, out_since null, overspeed_count, live_state, engine_cut bool, updated_at — **satu baris per unit**, sumber `/api/live`
- `alerts` id, unit_id, rental_id null, type enum(geofence_exit,geofence_return,overspeed,signal_lost,signal_back,overdue,battery_cut,theft_suspect,engine_cut,engine_restore), severity enum(info,peringatan,bahaya,kritis), message, data JSON, created_at, ack_at, ack_by, escalation_level tinyint
- `risk_events` id, renter_id, rental_id, kind, points, created_at
- `commands` id, device_id, type enum(engine_cut,engine_restore), status enum(pending,sent,done,failed), created_by, created_at, done_at
- `sim_control` id, scenario, unit_id null, status enum(pending,running,done), created_at (panel demo → simulator)
- `schema_migrations` version, applied_at

## API (JSON, prefix `/api`, sesi + CSRF header `X-CSRF-Token` untuk non-GET)
| Method | Path | Ket |
|---|---|---|
| GET | `/api/live?since=<ms>` | `{now, units:[...unit_live+plate+model+renter+rental], alerts:[baru sejak since]}` |
| GET | `/api/units/{id}/track?from&to` | titik untuk replay (maks 5.000, di-downsample) |
| POST | `/api/units/{id}/command` | `{type}` → baris `commands` + alert |
| GET/POST | `/api/units`, `/api/units/{id}` (PUT/DELETE) | CRUD armada |
| GET/POST | `/api/renters`, `/api/renters/{id}/verify`, `/api/renters/{id}/blacklist` | R1–R3 |
| GET/POST | `/api/rentals`, `/api/rentals/{id}/activate|return|cancel` | transaksi |
| GET | `/api/availability?start&end` | unit tersedia |
| GET | `/api/recap?from&to` | angka rekap |
| GET | `/api/alerts?state=open`, POST `/api/alerts/{id}/ack`, `/escalate` | insiden |
| POST | `/api/demo/scenario` | `{scenario, unit_id?}` hanya `DEMO_MODE=true` |

Ingest (tanpa sesi, tanpa CSRF; device harus terdaftar):
- `GET|POST /ingest/osmand` — lihat SIMULATOR.md. Balas `200 OK`. Jika `Accept: application/json`: `{"ok":true,"commands":[{"id":1,"type":"engine_cut"}]}`.
- `POST /ingest/commands/{id}/ack`.
- `GET /healthz` → `{"ok":true,"db":true}`.

Error format: `{"error":{"code":"VALIDATION","message":"...","fields":{...}}}` dengan status HTTP yang benar.

## Alur data
simulator/HP → `/ingest/osmand` → validasi & simpan `positions` → update `unit_live` → **Rules sinkron** (Geofence, Overspeed, TheftPattern parsial) → `alerts`.
`worker` tiap 15 dtk → Rules berbasis waktu (SignalLost, Overdue, eskalasi) + pruning `positions` > 30 hari.
Browser poll `/api/live` → interpolasi marker.

## Env (`.env.example`)
`APP_ENV, APP_URL, APP_KEY (hex 32 byte, untuk HMAC NIK), DB_*, MYSQL_ROOT_PASSWORD, DEMO_MODE, SIGNAL_LOST_SEC, OVERSPEED_KMH, ZONE_FEE_PER_HOUR, SIM_UNITS, SIM_INTERVAL_SEC, SIM_TIME_SCALE, TUNNEL_TOKEN, TRUSTED_PROXY_CIDR`.

## Konvensi
`declare(strict_types=1)` di semua file; uang = int rupiah; jarak = meter; kecepatan internal km/j (OsmAnd knot dikonversi ×1,852); waktu internal UTC, tampil `Asia/Jakarta`; tidak ada `echo` di Domain; log JSON ke stdout.
