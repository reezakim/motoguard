# PRODUCT — MotoGuard (Versi Operasional Rental)

## Positioning

MotoGuard adalah aplikasi operasional rental motor untuk satu usaha rental, dipakai **hanya oleh admin/petugas** (model teller). Tidak ada portal penyewa.

MotoGuard **tidak** melacak posisi kendaraan setelah diserahkan kepada penyewa. Sistem tidak terintegrasi dengan GPS fisik kendaraan, Traccar, SIM card, geofence otomatis, deteksi kecepatan/aki, atau matikan mesin jarak jauh.

## Peran Pengguna

| Role | Akses |
|---|---|
| `admin` | Seluruh operasional, verifikasi identitas & dokumen (wajib re-auth untuk preview dokumen), buka NIK/KK utuh, hapus lampiran, Peta Lokasi Penyewa, manajemen armada/sewa/insiden/blacklist, MFA, dan pengaturan cabang. |
| `petugas` | Operasional penyewaan/pengembalian/insiden. Buka NIK/KK utuh hanya dengan MFA yang diverifikasi dalam 10 menit terakhir. Akses dokumen (`view_documents`), koordinat presisi (`view_precise_location`), dan blacklist (`manage_blacklist`) hanya aktif bila diberikan secara eksplisit dan dicatat di audit. |

## Alur Utama

1. **Pendaftaran & Verifikasi Manual**: Petugas memasukkan data penyewa di `/penyewa`, lalu memeriksa dan memutuskan `lolos`, `perlu_perbaikan`, atau `ditolak`. Lampiran KTP, KK, SIM C, selfie, atau lainnya (JPG/PNG/WebP/PDF, maks 5 MB) diunggah dari detail penyewa. Penyewa lama yang NIK-nya hanya berupa HMAC diberi tanda "NIK perlu diisi ulang".
2. **Peta Lokasi Penyewa (`/lokasi`)**: Menampilkan 3 layer statis saja — cabang rental, lokasi pendaftaran (pin biru), dan titik rumah (pin hijau) — beserta banner bahwa peta bukan pelacakan motor real-time. Relasi motor yang sedang disewa ditampilkan sebagai informasi transaksi, bukan posisi kendaraan.
3. **Sewa & Serah Terima**: Petugas membuat sewa untuk penyewa yang `lolos` (`status = dipesan`, unit tetap `tersedia`), lalu menyerahkan unit (`aktif`, unit → `disewa`) dengan pencatatan petugas dan waktu serah terima.
4. **Keterlambatan, Insiden & Pengembalian**: Keterlambatan dideteksi dari `rentals.end_at < now` tanpa GPS. Petugas mencatat insiden operasional manual (`keterlambatan`, `gagal_hadir`, `kendala_komunikasi`, `kerusakan_unit`, `laporan_manual`). Pengembalian menghitung biaya dasar, denda keterlambatan, dan biaya tambahan manual (wajib alasan & aktor), memeriksa kondisi motor (`baik`/`rusak_ringan`/`rusak_berat`/`hilang_kelengkapan`), dan memperbarui skor risiko.

## Aturan Risiko (Non-GPS)

- **R1**: Validasi format 16-digit NIK dan kecocokan tanggal lahir/jenis kelamin + pemeriksaan foto manual oleh petugas. NIK dan nomor KK disimpan terenkripsi (bisa dibuka admin, tercatat di audit) + HMAC; di layar tersamar.
- **R2**: NIK yang sudah terdaftar (via HMAC) ditolak. No HP ganda memicu peninjauan manual (`perlu_cek_manual`).
- **R3**: Penyewa blacklist tidak dapat membuat/mengaktifkan sewa baru. Perubahan blacklist wajib alasan, re-auth, dan audit.
- **R6**: Skor risiko hanya berasal dari bukti transaksi & pemeriksaan petugas (`telat`, `telat_lama`, `bayar_kurang`, `kerusakan_unit`, `pelanggaran_manual`). Lokasi pendaftaran/rumah **tidak pernah** dipakai sebagai poin risiko.

## Di Luar Ruang Lingkup

- GPS fisik kendaraan, real-time vehicle tracking, geofence otomatis (R4), signal-lost/battery-cut (R5), overspeed, route replay, remote engine cut.
- OCR cloud / face recognition pihak ketiga pada MVP.
- Laporan keuangan / rekap pendapatan (`/rekap` dihapus).
