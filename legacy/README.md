# legacy/ — prototype asli (read-only)
Acuan **konten & fitur**, bukan acuan visual (gaya visual baru: skill `motoguard-ui`). Jangan diubah, jangan dibaca utuh; `grep` seperlunya.

| File | Isi yang berguna |
|---|---|
| `TelematicsService.php` | Struktur data unit/penyewa/telemetri, rumus denda R4 (ada hardcode 195 mnt, sudah dibuang) |
| `endpoint.php` | Daftar perintah dispatcher (riwayat rute, ulang notif WA, telepon, eskalasi engine cut) |
| `index.php`, `app.js`, `style.css` | Dashboard SVG statis: menu, panel detail unit, ringkasan armada |
| `moto_guard_interactive_prototype_1_5.html` | 5 halaman: `#page-1` daftar & verifikasi penyewa, `#page-2` skor risiko R1–R3, `#page-3` dashboard + geofence R4, `#page-4` insiden kendaraan hilang, `#page-5` pengembalian & R6 |
| `ref/*.pdf` | Proposal UTS & kuis CT. **Jangan dibuka**: sudah diringkas di `docs/PRODUCT.md` |
