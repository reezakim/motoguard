-- 006_customer_portal_roles: tambah role penyewa, relasi 1:1 users->renters, permission granular, metadata verifikasi & pengajuan sewa.

ALTER TABLE users
  MODIFY COLUMN role ENUM('admin','petugas','penyewa') NOT NULL DEFAULT 'petugas',
  ADD COLUMN renter_id INT UNSIGNED NULL AFTER role,
  ADD COLUMN permissions JSON NULL AFTER renter_id,
  ADD UNIQUE KEY uq_users_renter (renter_id),
  ADD CONSTRAINT fk_users_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE SET NULL;

ALTER TABLE renters
  MODIFY COLUMN verification ENUM('belum','menunggu_verifikasi','perlu_perbaikan','lolos','perlu_cek_manual','ditolak') NOT NULL DEFAULT 'belum',
  ADD COLUMN customer_note VARCHAR(500) NULL AFTER verification_note,
  ADD COLUMN reviewed_by INT UNSIGNED NULL AFTER customer_note,
  ADD COLUMN reviewed_at DATETIME(3) NULL AFTER reviewed_by,
  ADD CONSTRAINT fk_renters_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE rentals
  ADD COLUMN requested_by_customer TINYINT(1) NOT NULL DEFAULT 0 AFTER created_by,
  ADD COLUMN customer_note VARCHAR(500) NULL AFTER requested_by_customer,
  ADD COLUMN handover_location VARCHAR(255) NULL AFTER customer_note;
