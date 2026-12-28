-- 009_operational_rentals_incidents: biaya tambahan manual beralasan, kondisi pengembalian, serah terima, insiden operasional non-GPS, sumber risk event.

ALTER TABLE rentals ADD COLUMN extra_fee INT UNSIGNED NOT NULL DEFAULT 0 AFTER late_fee;
ALTER TABLE rentals ADD COLUMN extra_fee_reason VARCHAR(500) NULL AFTER extra_fee;
ALTER TABLE rentals ADD COLUMN extra_fee_by INT UNSIGNED NULL AFTER extra_fee_reason;
ALTER TABLE rentals ADD COLUMN return_condition VARCHAR(40) NULL AFTER returned_at;
ALTER TABLE rentals ADD COLUMN return_note VARCHAR(500) NULL AFTER return_condition;
ALTER TABLE rentals ADD COLUMN handover_by INT UNSIGNED NULL AFTER handover_location;
ALTER TABLE rentals ADD COLUMN handover_at DATETIME(3) NULL AFTER handover_by;
ALTER TABLE rentals ADD CONSTRAINT fk_rentals_extra_by FOREIGN KEY (extra_fee_by) REFERENCES users (id) ON DELETE SET NULL;
ALTER TABLE rentals ADD CONSTRAINT fk_rentals_handover_by FOREIGN KEY (handover_by) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE risk_events ADD COLUMN source VARCHAR(40) NOT NULL DEFAULT 'transaksi' AFTER points;
ALTER TABLE risk_events ADD COLUMN reason VARCHAR(500) NULL AFTER source;
ALTER TABLE risk_events ADD COLUMN recorded_by INT UNSIGNED NULL AFTER reason;
ALTER TABLE risk_events ADD CONSTRAINT fk_risk_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE alerts MODIFY COLUMN type ENUM(
    'geofence_exit','geofence_return','overspeed','signal_lost','signal_back','overdue','battery_cut','theft_suspect','engine_cut','engine_restore',
    'keterlambatan','gagal_hadir','kendala_komunikasi','kerusakan_unit','laporan_manual'
  ) NOT NULL;
ALTER TABLE alerts ADD COLUMN created_by INT UNSIGNED NULL AFTER ack_by;
ALTER TABLE alerts ADD CONSTRAINT fk_alerts_created_by FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL;
