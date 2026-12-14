-- 007_locations_consents_audit: lokasi penyewa terenkripsi, consent records, audit trail append-only, dan koordinat cabang rental.

CREATE TABLE renter_locations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  renter_id INT UNSIGNED NOT NULL,
  location_type ENUM('registration','home') NOT NULL,
  source ENUM('browser_gps','browser_gps_at_home','map_pin','admin_pin') NOT NULL,
  payload_ciphertext MEDIUMBLOB NOT NULL,
  payload_nonce VARBINARY(12) NOT NULL,
  payload_tag VARBINARY(16) NOT NULL,
  key_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  accuracy_m DECIMAL(9,2) NULL,
  captured_at DATETIME(3) NULL,
  received_at DATETIME(3) NOT NULL,
  is_current TINYINT(1) NOT NULL DEFAULT 1,
  verification_status ENUM('unverified','reviewed','rejected') NOT NULL DEFAULT 'unverified',
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  KEY ix_renter_loc_current (renter_id, location_type, is_current),
  KEY ix_renter_loc_type_current (location_type, is_current),
  CONSTRAINT fk_renter_loc_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE CASCADE,
  CONSTRAINT fk_renter_loc_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE consent_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  renter_id INT UNSIGNED NOT NULL,
  consent_type ENUM('identity_documents','registration_location','home_location') NOT NULL,
  policy_version VARCHAR(40) NOT NULL,
  purpose_text_hash CHAR(64) NOT NULL,
  accepted_at DATETIME(3) NOT NULL,
  withdrawn_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_consent_renter_type (renter_id, consent_type, accepted_at),
  CONSTRAINT fk_consent_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(50) NOT NULL,
  entity_id VARCHAR(64) NULL,
  result ENUM('success','denied','failure') NOT NULL,
  reason VARCHAR(500) NULL,
  request_id VARCHAR(64) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_audit_created (created_at),
  KEY ix_audit_actor (actor_user_id, created_at),
  KEY ix_audit_entity (entity_type, entity_id),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE branch_settings (
  id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  address VARCHAR(300) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  CONSTRAINT fk_branch_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO branch_settings (id, name, address, lat, lng)
VALUES (1, 'Cabang Utama MotoGuard', 'Jl. Dipatiukur, Kota Bandung', -6.891500, 107.617000);
