# PRODUCT — MotoGuard (Versi Operasional Rental)

## Positioning

MotoGuard adalah aplikasi operasional rental motor untuk satu usaha rental yang memisahkan **Portal Penyewa** dan **Dashboard Admin/Petugas**.

MotoGuard **tidak** melacak posisi kendaraan setelah diserahkan kepada penyewa. Sistem tidak terintegrasi dengan GPS fisik kendaraan, Traccar, SIM card, geofence otomatis, deteksi kecepatan/aki, atau matikan mesin jarak jauh.

## Peran Pengguna

| Role | Akses |
|---|---|
| `admin` | Seluruh operasional, verifikasi identitas & dokumen (wajib re-auth untuk preview dokumen), Peta Lokasi Penyewa, manajemen armada/sewa/insiden/blacklist, MFA, dan pengaturan cabang. |
| `petugas` | Operasional penyewaan/pengembalian/insiden. Akses dokumen (`view_documents`), koordinat presisi (`view_precise_location`), dan blacklist (`manage_blacklist`) hanya aktif bila diberikan secara eksplisit dan dicatat di audit. |
| `penyewa` | Portal mandiri terpisah: registrasi akun, profil sendiri, unggah dokumen privat (KTP/SIM C/selfie), input lokasi pendaftaran one-shot & titik rumah, katalog ketersediaan, pengajuan sewa, serta riwayat milik sendiri. Ditolak (403) pada seluruh halaman/API admin. |

## Alur Utama

1. **Pendaftaran & Verifikasi Manual**: Penyewa mendaftar di `/register` (status awal `menunggu_verifikasi`, tidak pernah otomatis lolos), mengunggah foto KTP/SIM C/selfie, serta mengirim lokasi pendaftaran one-shot dan titik rumah beserta persetujuan (consent) terpisah. Petugas memeriksa dokumen secara manual dan memutuskan `lolos`, `perlu_perbaikan`, atau `ditolak`.
2. **Peta Lokasi Penyewa (`/lokasi`)**: Menampilkan 3 layer statis saja — cabang rental, lokasi pendaftaran (pin biru), dan titik rumah (pin hijau) — beserta banner bahwa peta bukan pelacakan motor real-time. Relasi motor yang sedang disewa ditampilkan sebagai informasi transaksi, bukan posisi kendaraan.
3. **Katalog, Pengajuan & Serah Terima**: Penyewa yang sudah `lolos` mengajukan sewa (`status = dipesan`, unit tetap `tersedia`). Admin/petugas menyetujui dan menyerahkan unit (`aktif`, unit → `disewa`) dengan pencatatan petugas & waktu serah terima.
4. **Keterlambatan, Insiden & Pengembalian**: Keterlambatan dideteksi dari `rentals.end_at < now` tanpa GPS. Petugas mencatat insiden operasional manual (`keterlambatan`, `gagal_hadir`, `kendala_komunikasi`, `kerusakan_unit`, `laporan_manual`). Pengembalian menghitung biaya dasar, denda keterlambatan, dan biaya tambahan manual (wajib alasan & aktor), memeriksa kondisi motor (`baik`/`rusak_ringan`/`rusak_berat`/`hilang_kelengkapan`), dan memperbarui skor risiko.

## Aturan Risiko (Non-GPS)

- **R1**: Validasi format 16-digit NIK dan kecocokan tanggal lahir/jenis kelamin + pemeriksaan foto manual oleh petugas. NIK disimpan hanya sebagai HMAC + masked.
- **R2**: Deteksi duplikasi NIK/no HP (via HMAC) memicu peninjauan manual (`perlu_cek_manual`).
- **R3**: Penyewa blacklist tidak dapat membuat/mengaktifkan sewa baru. Perubahan blacklist wajib alasan, re-auth, dan audit.
- **R6**: Skor risiko hanya berasal dari bukti transaksi & pemeriksaan petugas (`telat`, `telat_lama`, `bayar_kurang`, `kerusakan_unit`, `pelanggaran_manual`). Lokasi pendaftaran/rumah **tidak pernah** dipakai sebagai poin risiko.

## Di Luar Ruang Lingkup

- GPS fisik kendaraan, real-time vehicle tracking, geofence otomatis (R4), signal-lost/battery-cut (R5), overspeed, route replay, remote engine cut.
- OCR cloud / face recognition pihak ketiga pada MVP.
- Laporan keuangan / rekap pendapatan (`/rekap` dihapus).
