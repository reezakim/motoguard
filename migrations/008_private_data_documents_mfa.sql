-- 008_private_data_documents_mfa: payload identitas terenkripsi, dokumen privat, MFA admin (TOTP + recovery codes), kolom legacy nullable untuk backfill.

CREATE TABLE renter_private_data (
  renter_id INT UNSIGNED NOT NULL PRIMARY KEY,
  payload_ciphertext MEDIUMBLOB NOT NULL,
  payload_nonce VARBINARY(12) NOT NULL,
  payload_tag VARBINARY(16) NOT NULL,
  key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  name_hmac CHAR(64) NULL,
  updated_at DATETIME(3) NOT NULL,
  KEY ix_renter_private_name_hmac (name_hmac),
  CONSTRAINT fk_renter_private_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE renter_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  renter_id INT UNSIGNED NOT NULL,
  document_type ENUM('ktp','sim_c','selfie') NOT NULL,
  storage_key VARCHAR(190) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size_bytes INT UNSIGNED NOT NULL,
  ciphertext_sha256 CHAR(64) NOT NULL,
  file_nonce VARBINARY(12) NOT NULL,
  file_auth_tag VARBINARY(16) NOT NULL,
  key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('pending_review','approved','rejected','deleted') NOT NULL DEFAULT 'pending_review',
  uploaded_at DATETIME(3) NOT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME(3) NULL,
  review_note VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_renter_docs_storage (storage_key),
  KEY ix_renter_docs_renter_type (renter_id, document_type, status),
  CONSTRAINT fk_renter_docs_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE CASCADE,
  CONSTRAINT fk_renter_docs_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE user_mfa (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  secret_ciphertext VARBINARY(255) NOT NULL,
  secret_nonce VARBINARY(12) NOT NULL,
  secret_tag VARBINARY(16) NOT NULL,
  key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  enabled_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_user_mfa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE user_recovery_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  used_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_recovery_user (user_id, used_at),
  CONSTRAINT fk_recovery_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Buat kolom legacy nullable agar command backfill PHP dapat mengosongkan plaintext setelah terenkripsi dan terverifikasi.
ALTER TABLE renters
  MODIFY COLUMN name VARCHAR(120) NULL,
  MODIFY COLUMN gender ENUM('L','P') NULL,
  MODIFY COLUMN birth_date DATE NULL;
