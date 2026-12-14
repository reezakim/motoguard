# PRODUCT SCOPE — MotoGuard Versi Operasional Rental

## 1. Positioning

MotoGuard adalah sistem administrasi dan pengawasan operasional untuk satu usaha rental motor. Sistem membantu admin mengenali penyewa, mencatat lokasi penyewa, mengelola armada/transaksi, dan menindaklanjuti keterlambatan.

MotoGuard **tidak** mengetahui posisi motor setelah diserahkan kepada penyewa. Sistem tidak mempunyai GPS fisik kendaraan, tidak melacak perjalanan, dan tidak dapat mendeteksi motor keluar kota secara otomatis.

## 2. Jenis pengguna

| Role | Akses |
|---|---|
| `admin` | Seluruh fungsi operasional, pengelolaan akun, melihat lokasi presisi, akses dokumen sesuai kebutuhan, konfigurasi dan audit. |
| `petugas` | Operasional penyewaan/pengembalian sesuai izin. Akses dokumen dan lokasi presisi hanya jika diberikan secara eksplisit dan tercatat. Tidak dapat mengelola akun admin atau konfigurasi keamanan. |
| `penyewa` | Mengelola profil sendiri, mengirim dokumen dan lokasi miliknya, mengajukan sewa, melihat status dan riwayat sendiri. Tidak boleh mengakses data penyewa lain atau halaman admin. |

Akses wajib ditentukan di backend. Menyembunyikan menu di frontend bukan kontrol keamanan.

## 3. Portal penyewa

### Halaman P1 — Daftar dan lengkapi identitas

- Registrasi akun email/password.
- Nama lengkap, nomor HP, tanggal lahir, dan field yang memang diperlukan untuk aturan verifikasi.
- Unggah KTP, SIM C, dan selfie.
- Ambil satu titik lokasi pendaftaran menggunakan browser Geolocation API setelah penjelasan/izin yang eksplisit.
- Fallback manual jika izin lokasi ditolak atau browser tidak mendukung.
- Alamat domisili dan titik rumah dipilih pada peta.
- Persetujuan pemrosesan dokumen dan lokasi dicatat terpisah berdasarkan tujuan dan versi pemberitahuan privasi.
- Status awal: menunggu pemeriksaan admin.

OCR, face matching otomatis, liveness otomatis, dan pemeriksaan identitas pihak ketiga **bukan syarat MVP**. Petugas memeriksa dokumen dan selfie secara manual. Jangan menampilkan persentase kemiripan palsu.

### Halaman P2 — Status verifikasi

Penyewa hanya melihat status miliknya sendiri:

- Menunggu pemeriksaan.
- Perlu perbaikan dokumen/data.
- Disetujui.
- Ditolak dengan penjelasan yang aman dan tidak membocorkan aturan anti-fraud internal.

### Halaman P3 — Katalog dan pengajuan sewa

- Lihat daftar motor dan status ketersediaan.
- Pilih periode sewa dan ajukan permintaan.
- Jangan mengubah unit menjadi `disewa` sebelum admin menyetujui dan transaksi diaktifkan.
- Tampilkan syarat, durasi, tarif dan biaya yang relevan sebelum pengajuan.
- Tidak ada tombol “pantau motor” atau peta lokasi motor.

### Halaman P4 — Riwayat dan status

- Status permintaan sewa.
- Detail motor yang disetujui, waktu mulai/jatuh tempo dan lokasi serah terima jika dicatat admin.
- Riwayat sewa penyewa yang sedang login saja.
- Ajukan pengembalian atau hubungi admin sesuai alur operasional yang tersedia.

## 4. Dashboard admin

| Menu | Isi |
|---|---|
| Dashboard | Pengajuan baru, verifikasi menunggu, armada tersedia/disewa/perawatan, keterlambatan |
| Penyewa | Profil, dokumen privat, lokasi pendaftaran, titik rumah, riwayat sewa, status verifikasi dan risiko |
| Verifikasi | Pemeriksaan KTP/SIM/selfie secara manual, catatan keputusan, persetujuan/penolakan |
| Armada | CRUD motor, plat, model, tarif operasional, status dan catatan |
| Pengajuan/Sewa | Persetujuan, jadwal, penyerahan unit, perubahan status dan pembatalan |
| Peta Lokasi Penyewa | Marker cabang, lokasi pendaftaran, titik rumah; pencarian/filter berdasarkan penyewa atau status |
| Insiden Operasional | Keterlambatan, gagal hadir, masalah komunikasi, laporan manual dan eskalasi |
| Pengembalian | Waktu kembali, kondisi motor, biaya keterlambatan, biaya tambahan beralasan, pembaruan risiko |
| Pengaturan | Akun, hak akses, lokasi cabang, kebijakan privasi dan konfigurasi |

Jangan menambah halaman `Rekap Keuangan`, pendapatan bulanan, chart pemasukan, atau laporan laba-rugi.

## 5. Pemetaan prototipe HTML halaman 1–5

| Halaman prototipe | Versi baru | Perubahan |
|---|---|---|
| 1. Pendaftaran & verifikasi | Form pendaftaran penyewa | Berpindah ke portal penyewa. Dokumen dan lokasi dikumpulkan; hasil pemeriksaan masuk ke admin. |
| 2. Hasil verifikasi & skor risiko | Detail pemeriksaan admin | Tetap admin-only. R1–R3 dapat dipertahankan dengan keputusan final oleh petugas. |
| 3. Dashboard pemantauan kendaraan | Peta lokasi penyewa | Hapus marker posisi motor, live status, geofence, dan biaya luar zona otomatis. Tampilkan cabang, titik pendaftaran, dan titik rumah. |
| 4. Penanganan kendaraan hilang | Insiden operasional | Hapus sinyal GPS, titik terakhir kendaraan, dugaan pelarian berbasis lokasi, dan remote engine action. Ganti dengan keterlambatan dan kejadian yang dicatat petugas. |
| 5. Pengembalian & pembaruan risiko | Pengembalian | Pertahankan pemeriksaan kondisi, waktu kembali, denda keterlambatan dan pembaruan risk score. Biaya tambahan hanya manual + alasan, bukan R4 otomatis. |

## 6. Aturan risiko yang realistis tanpa GPS

- **R1**: Validasi format NIK dan konsistensi data yang diperlukan. Verifikasi foto dilakukan manual oleh petugas. Hasil OCR (jika nanti ditambahkan) hanya membantu input, bukan bukti identitas final.
- **R2**: Duplikasi NIK/nomor HP berdasarkan HMAC memicu pemeriksaan manual.
- **R3**: Penyewa yang diblacklist tidak dapat membuat penyewaan baru. Perubahan blacklist harus disertai alasan dan audit.
- **R4**: Pengawasan keluar zona otomatis dihapus karena tidak ada GPS kendaraan. Jangan menghitung biaya luar zona otomatis.
- **R5**: Deteksi sinyal hilang dan baterai dicabut dihapus. Keterlambatan tetap dapat dideteksi berdasarkan `end_at`/`returned_at` tanpa GPS.
- **R6**: Risk score hanya berasal dari peristiwa yang dapat dibuktikan melalui transaksi/pemeriksaan petugas, seperti keterlambatan dan pelanggaran yang dicatat manual. Sediakan alasan, sumber, dan petugas pencatat.

Jangan menambahkan poin risiko otomatis dari lokasi pendaftaran atau titik rumah. Lokasi bukan indikator kriminalitas.

## 7. Navigasi dan terminology

Ganti label:

- “Peta Live” → “Peta Lokasi Penyewa”.
- “Pantau Armada” → “Lokasi Penyewa & Armada”.
- “Sinyal Hilang” → hapus dari status operasional.
- “Lokasi terakhir motor” → hapus.
- “Keluar zona” → hapus dari otomasi.
- “GPS aktif” → hapus.

Gunakan label yang jujur:

- “Lokasi pendaftaran (tercatat pada …)”.
- “Titik rumah (diisi/dipilih penyewa)”.
- “Belum diverifikasi petugas”.
- “Motor sedang disewa oleh …” sebagai informasi relasi transaksi, bukan lokasi.

## 8. Di luar lingkup

- GPS kendaraan fisik dan real-time tracking.
- Traccar, MQTT, tracker, SIM card, dan pemasangan perangkat.
- Geofence otomatis dan deteksi keluar kota.
- Remote engine cut/engine restore.
- Replay rute kendaraan.
- Deteksi sinyal hilang, aki dicabut, atau kecepatan.
- OCR cloud atau face-recognition cloud pada MVP.
- Payment gateway, pembayaran online, multi-cabang, aplikasi mobile native.
- Laporan keuangan/pendapatan.
