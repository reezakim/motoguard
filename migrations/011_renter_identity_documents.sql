-- 011_renter_identity_documents: HMAC nomor KK dan jenis lampiran KK/lainnya.
-- NIK, KK, dan alamat KTP disimpan di payload terenkripsi renter_private_data (tanpa kolom plaintext).

ALTER TABLE renters
  ADD COLUMN kk_hmac CHAR(64) NULL AFTER nik_masked,
  ADD KEY ix_renters_kk_hmac (kk_hmac);

ALTER TABLE renter_documents
  MODIFY COLUMN document_type ENUM('ktp','kk','sim_c','selfie','lainnya') NOT NULL,
  ADD COLUMN label VARCHAR(80) NULL AFTER document_type;
