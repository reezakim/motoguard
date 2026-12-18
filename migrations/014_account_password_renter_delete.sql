-- 014: ganti kata sandi sendiri (sesi lain keluar) dan hapus penyewa.
-- password_changed_at: sesi yang masuk sebelum waktu ini dianggap tidak sah.
-- deleted_at: penyewa yang punya riwayat sewa dihapus dengan mengosongkan data pribadinya;
--             barisnya tetap ada agar riwayat sewa dan pembukuan utuh.
ALTER TABLE users ADD COLUMN password_changed_at DATETIME(3) NULL AFTER password_hash;
ALTER TABLE renters ADD COLUMN deleted_at DATETIME(3) NULL AFTER created_at;
