-- R4 live: akumulasi menit luar zona dari episode yang sudah selesai (keluar → kembali) per transaksi.
ALTER TABLE rentals ADD COLUMN zone_minutes DECIMAL(8,1) NOT NULL DEFAULT 0 AFTER zone_fee;
