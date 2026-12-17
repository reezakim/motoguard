-- 010_admin_filter_indexes: indeks terarah untuk filter & paginasi server-side halaman admin.

ALTER TABLE renters
  ADD KEY ix_renters_verif_created (verification, created_at);

ALTER TABLE units
  ADD KEY ix_units_status_code (status, code);

ALTER TABLE rentals
  ADD KEY ix_rentals_status_start (status, start_at);

ALTER TABLE alerts
  ADD KEY ix_alerts_ack_sev_created (ack_at, severity, created_at);
