# ARCH — MotoGuard

## Struktur Repository

```text
public/              index.php (front controller), assets/{css,js,icons,fonts,vendor/leaflet}
src/                 MotoGuard\ (PSR-4)
  Auth/              Auth (Argon2id, rate limit, RBAC default-deny, ownership, timeout, MFA, re-auth)
  Security/          Crypto (AES-256-GCM + AAD), CryptoException, ImageSanitizer (GD),
                     DocumentStorage (private dir luar webroot), MfaService (spomky-labs/otphp)
  Http/              Router, Request (termasuk $_FILES), Response, Kernel (CSP, selective Permissions-Policy),
                     Session/{PhpSession,ArraySession}, Csrf, View, Page (layout admin)
  Controllers/       AdminLocationController, AdminDocumentController,
                     MfaController, PageController, RenterController, RentalController, ArmadaController,
                     AvailabilityController, ApiAlertController, AuthController, HealthController
                     (+ legacy dev-only: Ingest*, ApiLive*, Engine*, Replay*, Demo*)
  Repo/              RenterRepo, RenterPrivateDataRepo, LocationRepo, DocumentRepo, ConsentRepo,
                     AuditRepo, RentalRepo, UnitRepo, AlertRepo (+ legacy: Device*, Position*, UnitLive*, Command*)
  Rental/            Returns (pengembalian operasional non-GPS)
  Rules/             RiskScore (R6), Escalation, aturan posisi HP (zona, ngebut, sinyal, baterai)
  Worker/            Worker (default produksi: overdue timestamp + eskalasi operasional)
  Support/           Db, Env, Clock, Log (redaksi PII rekursif), Migrator, Seeder, DocumentIntake (unggah dokumen)
templates/           layout.php, pages/, partials/
bin/                 migrate.php, backfill-private-data.php, create-user.php, worker.php, seed.php (+ legacy simulator)
migrations/          001_init.sql .. 011_renter_identity_documents.sql (inkremental, non-destruktif)
scripts/             backup.sh (age), restore-drill.sh (age), smoke.sh, init-test-db.sql
tests/               Unit/, Integration/ (termasuk RoleIsolation, AdminOnly, LocationPrivacy,
                     DocumentSecurity, MfaAndSessionSecurity, PrivateDataBackfill, ProductionHardening)
```

## Skema Database Tambahan (Migrasi 006–012)

- `006_customer_portal_roles.sql`: role `penyewa`, `users.renter_id` (unique FK 1:1), `users.permissions` JSON, status verifikasi penyewa (`menunggu_verifikasi`, `perlu_perbaikan`), `customer_note`, `reviewed_by`, `reviewed_at`, kolom pengajuan & serah terima pada `rentals`.
- `007_locations_consents_audit.sql`: `renter_locations` (payload koordinat & alamat terenkripsi AES-256-GCM), `consent_records`, `audit_logs` (append-only), `branch_settings`.
- `008_private_data_documents_mfa.sql`: `renter_private_data` (payload `full_name`, `birth_date`, `gender`, `phone_number` terenkripsi + blind index `name_hmac`), `renter_documents` (metadata dokumen privat), `user_mfa`, `user_recovery_codes`, kolom legacy `renters.{name,gender,birth_date}` dijadikan nullable pasca-backfill.
- `009_operational_rentals_incidents.sql`: `rentals.{extra_fee,extra_fee_reason,extra_fee_by,return_condition,return_note,handover_by,handover_at}`, `risk_events.{source,reason,recorded_by}`, tipe insiden operasional non-GPS pada `alerts`.
- `011_renter_identity_documents.sql`: `renters.kk_hmac`, jenis lampiran `kk`/`lainnya` + `renter_documents.label`. Payload `renter_private_data` kini juga memuat `nik`, `kk`, `address_ktp`, `rt_rw`, `kel_desa`, `kecamatan`, `religion`, `occupation`.
- `012_phone_tracking.sql`: `devices.kind` (`tracker`/`phone`), `devices.{rental_id,revoked_at}`, `consent_records` jenis `phone_tracking` + `rental_id`/`recorded_by`, alert `phone_battery_low`.
- `positions`, `unit_live`, `devices`, `zones` dipakai untuk pelacakan HP penyewa; `commands` tidak dipakai lagi (dipertahankan, tidak dihapus).

## Pemisahan Kunci Kriptografi

| Variabel | Penggunaan |
|---|---|
| `APP_KEY` | HMAC-SHA256 untuk NIK, nomor KK, nomor HP, dan blind index nama (`name_hmac`). |
| `DATA_ENCRYPTION_KEY` | AES-256-GCM (dengan AAD per record/pemilik) untuk `renter_private_data`, `renter_locations`, dan `user_mfa`. |
| `DOCUMENT_ENCRYPTION_KEY` | AES-256-GCM (dengan AAD + verifikasi SHA-256 ciphertext) khusus berkas di `PRIVATE_STORAGE_DIR`. |
| `BACKUP_AGE_RECIPIENT` | Public key `age` untuk enkripsi backup DB & dokumen privat (private key disimpan offline). |

Semua operasi kriptografi bersifat **fail-closed**: jika kunci hilang atau tidak valid, operasi dibatalkan (HTTP 503 / exit non-zero), tidak pernah fallback ke plaintext.
