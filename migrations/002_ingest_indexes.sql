-- 002: indeks untuk rate limit ingest (paket per device per detik berdasarkan waktu terima)
ALTER TABLE positions ADD KEY ix_positions_device_received (device_id, received_at);
