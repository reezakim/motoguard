# MotoGuard — Antigravity Implementation Pack

Dokumen ini adalah arahan revisi produk MotoGuard berdasarkan repository `motoguard-20261210.zip` dan prototipe `legacy/moto_guard_interactive_prototype_1_5.html` (halaman 1–5).

## Keputusan produk yang sudah dikunci

1. MotoGuard dipakai oleh satu usaha rental: **portal penyewa** untuk pendaftaran/pengajuan dan **dashboard admin/petugas** untuk operasional.
2. **Tidak ada integrasi GPS fisik kendaraan** dalam ruang lingkup proyek. Jangan mengimplementasikan Traccar Client, GPS tracker, SIM card, perangkat IoT, telematics, atau biaya hardware.
3. Lokasi yang dikumpulkan hanya:
   - **Lokasi pendaftaran**: satu kali saat penyewa mendaftar, menggunakan Browser Geolocation setelah tombol dan penjelasan izin yang jelas. Jika ditolak/tidak tersedia, sediakan fallback pin manual dan tandai sumbernya.
   - **Titik rumah/domisili**: alamat yang diisi penyewa dan pin yang dipilih sendiri di peta. Tombol “Gunakan lokasi saya” hanya boleh dipakai jika penyewa sedang berada di rumah. Titik ini adalah pernyataan penyewa, bukan bukti alamat terverifikasi.
4. Peta admin hanya menunjukkan **lokasi cabang rental, titik pendaftaran, dan titik rumah penyewa**. Peta tidak menunjukkan lokasi motor berjalan.
5. Laporan keuangan/rekap pendapatan bukan bagian produk. Biaya operasional yang diperlukan dalam transaksi dan pengembalian tetap boleh dicatat.
6. Keamanan dan kerahasiaan data pelanggan adalah prioritas tertinggi. Dokumen KTP/SIM/selfie dan alamat/koordinat rumah tidak boleh tersedia sebagai file publik.
7. Pertahankan stack existing: PHP 8.5 tanpa framework, MySQL 8.4, vanilla JS, CSS existing, Leaflet, Docker Compose. Jangan migrasi ke Laravel/Rust/React atau menambahkan service berbayar tanpa alasan teknis dan persetujuan eksplisit.

## Cara memakai dokumen ini

1. Buka repository MotoGuard yang diekstrak dari ZIP.
2. Salin folder `docs/antigravity/` ke repository jika belum tersedia.
3. Berikan `ANTIGRAVITY_TASK.md` kepada Google Antigravity sebagai task utama.
4. Minta Antigravity membaca seluruh dokumen dalam folder ini sebelum mengubah kode.
5. Implementasikan bertahap. Jangan mencoba mengerjakan semua fase sekaligus.

## Urutan membaca

1. `ANTIGRAVITY_TASK.md` — instruksi utama dan batasan yang tidak boleh dilanggar.
2. `REPO_AUDIT.md` — kondisi repository yang ditemukan dan risiko existing.
3. `PRODUCT_SCOPE.md` — fitur dan pembagian halaman penyewa/admin.
4. `LOCATION_AND_MAP_SPEC.md` — sumber lokasi, UX peta dan batas klaim sistem.
5. `SECURITY_REQUIREMENTS.md` — persyaratan keamanan wajib.
6. `DATA_MODEL_AND_API.md` — rancangan migrasi database dan endpoint.
7. `IMPLEMENTATION_PLAN.md` — fase, urutan kerja, dan acceptance criteria.

## Catatan kondisi awal

Dokumen ini belum mengubah kode aplikasi. Isinya adalah spesifikasi implementasi untuk Antigravity. Jangan menyatakan fitur selesai sebelum perubahan kode, test, dan pemeriksaan keamanan benar-benar dilakukan.
