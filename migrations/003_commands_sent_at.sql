-- 003: waktu kirim perintah (untuk kirim ulang bila tidak di-ack)
ALTER TABLE commands ADD COLUMN sent_at DATETIME(3) NULL AFTER created_at;
