-- 013_unit_photo: foto motor. photo_path = kunci acak berkas di PRIVATE_STORAGE_DIR/unit-photos (bukan path web).
ALTER TABLE units ADD COLUMN photo_path VARCHAR(255) NULL AFTER notes;
