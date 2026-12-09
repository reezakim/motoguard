-- 001_init: seluruh skema awal MotoGuard (ARCH.md §Skema). Waktu UTC DATETIME(3).

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','petugas') NOT NULL DEFAULT 'petugas',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NOT NULL,
  at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_login_ip_at (ip, at),
  KEY ix_login_email_at (email, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE zones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  kind ENUM('izin','terlarang') NOT NULL DEFAULT 'izin',
  polygon JSON NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE units (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  plate VARCHAR(20) NOT NULL,
  model VARCHAR(80) NOT NULL,
  daily_rate INT UNSIGNED NOT NULL,
  status ENUM('tersedia','disewa','perawatan','nonaktif') NOT NULL DEFAULT 'tersedia',
  notes VARCHAR(500) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_units_code (code),
  UNIQUE KEY uq_units_plate (plate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE devices (
  id VARCHAR(64) NOT NULL PRIMARY KEY,
  unit_id INT UNSIGNED NULL,
  kind ENUM('sim','traccar','gt06') NOT NULL DEFAULT 'sim',
  label VARCHAR(120) NULL,
  last_seen_at DATETIME(3) NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_devices_unit (unit_id),
  CONSTRAINT fk_devices_unit FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE renters (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(120) NOT NULL,
  nik_hmac CHAR(64) NOT NULL,
  nik_masked VARCHAR(20) NOT NULL,
  phone_hmac CHAR(64) NOT NULL,
  phone_masked VARCHAR(20) NOT NULL,
  gender ENUM('L','P') NOT NULL,
  birth_date DATE NOT NULL,
  sim_valid_until DATE NULL,
  verification ENUM('belum','lolos','perlu_cek_manual','ditolak') NOT NULL DEFAULT 'belum',
  verification_note VARCHAR(500) NULL,
  risk_score INT NOT NULL DEFAULT 0,
  blacklisted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_renters_code (code),
  KEY ix_renters_nik (nik_hmac),
  KEY ix_renters_phone (phone_hmac)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE rentals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  unit_id INT UNSIGNED NOT NULL,
  renter_id INT UNSIGNED NOT NULL,
  zone_id INT UNSIGNED NULL,
  start_at DATETIME(3) NOT NULL,
  end_at DATETIME(3) NOT NULL,
  returned_at DATETIME(3) NULL,
  status ENUM('dipesan','aktif','selesai','batal') NOT NULL DEFAULT 'dipesan',
  payment ENUM('belum','sebagian','lunas') NOT NULL DEFAULT 'belum',
  daily_rate INT UNSIGNED NOT NULL,
  base_fee INT UNSIGNED NOT NULL DEFAULT 0,
  zone_fee INT UNSIGNED NOT NULL DEFAULT 0,
  late_fee INT UNSIGNED NOT NULL DEFAULT 0,
  total INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  UNIQUE KEY uq_rentals_code (code),
  KEY ix_rentals_unit_period (unit_id, start_at, end_at),
  KEY ix_rentals_status (status),
  KEY ix_rentals_renter (renter_id),
  CONSTRAINT fk_rentals_unit FOREIGN KEY (unit_id) REFERENCES units (id),
  CONSTRAINT fk_rentals_renter FOREIGN KEY (renter_id) REFERENCES renters (id),
  CONSTRAINT fk_rentals_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE SET NULL,
  CONSTRAINT fk_rentals_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE positions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  device_id VARCHAR(64) NOT NULL,
  unit_id INT UNSIGNED NULL,
  recorded_at DATETIME(3) NOT NULL,
  received_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  speed_kmh SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  heading SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  battery TINYINT UNSIGNED NULL,
  charging TINYINT(1) NULL,
  ignition TINYINT(1) NULL,
  accuracy_m SMALLINT UNSIGNED NULL,
  attrs JSON NULL,
  KEY ix_positions_unit_time (unit_id, recorded_at),
  KEY ix_positions_device_time (device_id, recorded_at),
  KEY ix_positions_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE unit_live (
  unit_id INT UNSIGNED NOT NULL PRIMARY KEY,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  speed_kmh SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  heading SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  battery TINYINT UNSIGNED NULL,
  ignition TINYINT(1) NULL,
  recorded_at DATETIME(3) NULL,
  in_zone TINYINT(1) NOT NULL DEFAULT 1,
  out_since DATETIME(3) NULL,
  overspeed_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  live_state ENUM('parkir','bergerak','luar_zona','ngebut','sinyal_hilang','mesin_mati_paksa','telat') NOT NULL DEFAULT 'parkir',
  engine_cut TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  KEY ix_unit_live_updated (updated_at),
  CONSTRAINT fk_unit_live_unit FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE alerts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  unit_id INT UNSIGNED NOT NULL,
  rental_id INT UNSIGNED NULL,
  type ENUM('geofence_exit','geofence_return','overspeed','signal_lost','signal_back','overdue','battery_cut','theft_suspect','engine_cut','engine_restore') NOT NULL,
  severity ENUM('info','peringatan','bahaya','kritis') NOT NULL DEFAULT 'info',
  message VARCHAR(500) NOT NULL,
  data JSON NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  ack_at DATETIME(3) NULL,
  ack_by INT UNSIGNED NULL,
  escalation_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  KEY ix_alerts_created (created_at),
  KEY ix_alerts_unit_type (unit_id, type, created_at),
  KEY ix_alerts_open (ack_at, created_at),
  CONSTRAINT fk_alerts_unit FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE CASCADE,
  CONSTRAINT fk_alerts_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL,
  CONSTRAINT fk_alerts_ack_by FOREIGN KEY (ack_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE risk_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  renter_id INT UNSIGNED NOT NULL,
  rental_id INT UNSIGNED NULL,
  kind VARCHAR(40) NOT NULL,
  points INT NOT NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_risk_renter (renter_id, created_at),
  CONSTRAINT fk_risk_renter FOREIGN KEY (renter_id) REFERENCES renters (id) ON DELETE CASCADE,
  CONSTRAINT fk_risk_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE commands (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  device_id VARCHAR(64) NOT NULL,
  type ENUM('engine_cut','engine_restore') NOT NULL,
  status ENUM('pending','sent','done','failed') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  done_at DATETIME(3) NULL,
  KEY ix_commands_device_status (device_id, status),
  CONSTRAINT fk_commands_device FOREIGN KEY (device_id) REFERENCES devices (id) ON DELETE CASCADE,
  CONSTRAINT fk_commands_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE sim_control (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  scenario VARCHAR(40) NOT NULL,
  unit_id INT UNSIGNED NULL,
  status ENUM('pending','running','done') NOT NULL DEFAULT 'pending',
  created_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  KEY ix_sim_control_status (status, created_at),
  CONSTRAINT fk_sim_control_unit FOREIGN KEY (unit_id) REFERENCES units (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
