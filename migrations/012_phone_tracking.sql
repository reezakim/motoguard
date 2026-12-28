-- 012_phone_tracking: perangkat per sewa (HP penyewa via Traccar Client), persetujuan pelacakan, alert baterai HP.

ALTER TABLE devices
  MODIFY COLUMN kind ENUM('sim','traccar','gt06','tracker','phone') NOT NULL DEFAULT 'tracker';

UPDATE devices SET kind = 'tracker' WHERE kind <> 'phone';

-- Unik per unit dilepas: HP penyewa dan alat lama bisa menunjuk unit yang sama.
ALTER TABLE devices MODIFY COLUMN kind ENUM('tracker','phone') NOT NULL DEFAULT 'tracker';
ALTER TABLE devices ADD COLUMN rental_id INT UNSIGNED NULL AFTER unit_id;
ALTER TABLE devices ADD COLUMN revoked_at DATETIME(3) NULL AFTER last_seen_at;
ALTER TABLE devices ADD KEY ix_devices_unit (unit_id);
ALTER TABLE devices DROP INDEX uq_devices_unit;
ALTER TABLE devices ADD CONSTRAINT fk_devices_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL;

ALTER TABLE consent_records MODIFY COLUMN consent_type ENUM('identity_documents','registration_location','home_location','phone_tracking') NOT NULL;
ALTER TABLE consent_records ADD COLUMN rental_id INT UNSIGNED NULL AFTER renter_id;
ALTER TABLE consent_records ADD COLUMN recorded_by INT UNSIGNED NULL AFTER withdrawn_at;
ALTER TABLE consent_records ADD CONSTRAINT fk_consent_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL;
ALTER TABLE consent_records ADD CONSTRAINT fk_consent_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE alerts
  MODIFY COLUMN type ENUM(
    'geofence_exit','geofence_return','overspeed','signal_lost','signal_back','overdue','battery_cut','theft_suspect','engine_cut','engine_restore',
    'keterlambatan','gagal_hadir','kendala_komunikasi','kerusakan_unit','laporan_manual','phone_battery_low'
  ) NOT NULL;
