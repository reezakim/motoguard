# LOCATION & MAP SPEC — Lokasi Pendaftaran dan Titik Rumah

## 1. Prinsip utama

MotoGuard hanya mengumpulkan dua lokasi milik penyewa:

1. **Lokasi pendaftaran** — perkiraan posisi perangkat saat proses pendaftaran dilakukan.
2. **Titik rumah/domisili** — lokasi yang dinyatakan penyewa sebagai alamat rumah/domisili.

Lokasi ini bukan posisi kendaraan dan bukan tracking berkelanjutan. NIK tidak dapat digunakan untuk mendapatkan koordinat GPS. Alamat KTP tidak otomatis sama dengan tempat tinggal saat ini.

## 2. Lokasi pendaftaran

### UX

- Tampilkan alasan pengumpulan lokasi sebelum browser meminta izin.
- Tombol harus eksplisit, misalnya **“Ambil lokasi pendaftaran sekarang”**.
- Hanya panggil `navigator.geolocation.getCurrentPosition()` setelah klik pengguna.
- Jangan panggil `watchPosition()` dan jangan mengambil lokasi diam-diam saat page load.
- Tampilkan koordinat dalam bentuk ringkas, nilai akurasi (meter), dan waktu pengambilan sebelum penyewa mengirim formulir.
- Minta konfirmasi penyewa bahwa titik tersebut sesuai dengan lokasi perangkat saat pendaftaran.
- Jika izin ditolak, timeout, atau browser tidak mendukung, jangan membuat koordinat perkiraan dari IP. Tawarkan pin manual pada peta dan tandai sumbernya `map_pin`.

### Data yang dicatat

- `location_type = registration`
- `source = browser_gps` atau `map_pin`
- latitude/longitude (dienkripsi sebelum disimpan)
- `accuracy_m` bila tersedia
- `captured_at` (waktu perangkat dan waktu penerimaan server, simpan UTC)
- status `unverified` sampai diperiksa, bila proses bisnis memerlukan pemeriksaan manual
- referensi consent/purpose version

Lokasi browser hanya membuktikan bahwa browser mengirim koordinat pada saat itu. Browser/device dapat disimulasikan atau dimanipulasi; data tidak membuktikan pemilik akun berada di lokasi tersebut atau bahwa lokasi itu adalah rumahnya. Tampilkan status belum diverifikasi dan jangan gunakan sebagai bukti anti-fraud tunggal.

## 3. Titik rumah/domisili

### UX

- Minta penyewa mengisi alamat domisili saat ini (jalan/nomor, RT/RW bila relevan, kelurahan/desa, kecamatan, kota/kabupaten, provinsi, kode pos bila tersedia).
- Berikan peta untuk memilih titik rumah dengan klik/drag marker.
- Sediakan tombol **“Saya sedang berada di rumah — gunakan lokasi perangkat”**. Tombol ini menggunakan one-shot geolocation dan baru tersedia setelah pengguna menekan tombol.
- Tambahkan konfirmasi eksplisit: “Saya menyatakan titik ini adalah alamat rumah/domisili saya saat ini.”
- Jangan auto-geocode alamat melalui pihak ketiga pada MVP. Penyewa memilih titik sendiri pada peta. Jangan mengirim alamat/koordinat privat ke layanan geocoding eksternal.
- Tandai bahwa titik belum diverifikasi petugas. GPS akurat bukan bukti alamat.
- Sediakan fitur ubah alamat/titik rumah. Perubahan harus menghasilkan audit log dan mempertahankan riwayat perubahan yang diperlukan.

### Sumber data yang diizinkan

- `browser_gps_at_home`: perangkat memperoleh lokasi ketika pengguna menegaskan sedang berada di rumah.
- `map_pin`: pengguna memilih titik secara manual di peta.
- `admin_pin`: petugas mengoreksi titik setelah proses verifikasi yang dicatat.

Jangan memakai `ktp_geocode` sebagai titik rumah final. Jika alamat pada KTP disimpan untuk kepentingan pemeriksaan, labeli sebagai alamat dokumen, terpisah dari alamat domisili saat ini.

## 4. Halaman admin: Peta Lokasi Penyewa

### Layer marker

| Layer | Marker | Arti |
|---|---|---|
| Cabang rental | Pin cabang | Lokasi kantor/cabang yang ditetapkan admin |
| Lokasi pendaftaran | Pin biru | Posisi perangkat/pin saat mendaftar, dengan waktu dan sumber |
| Titik rumah | Pin hijau | Lokasi domisili yang dipilih/dinyatakan penyewa |

Tidak boleh ada marker sepeda motor berdasarkan titik rumah penyewa. Tidak boleh ada garis rute, speed, heading, baterai GPS, last signal, atau status kendaraan bergerak.

### Panel detail marker

Tampilkan:

- kode dan nama penyewa;
- kategori titik (pendaftaran/rumah/cabang);
- alamat jika diizinkan role;
- sumber data;
- tanggal/waktu tercatat;
- nilai akurasi jika berasal dari browser;
- status verifikasi alamat (belum diperiksa/diperiksa manual);
- unit dan transaksi aktif sebagai relasi administratif, bukan posisi aktual kendaraan.

### Filter

- Semua penyewa / penyewa aktif / menunggu verifikasi.
- Jenis lokasi: pendaftaran / rumah.
- Cari nama atau kode penyewa.
- Tampilkan titik rumah dan pendaftaran secara terpisah; jangan menggabungkan atau menghitung jarak untuk menentukan risiko.

### Label dan status

Selalu tampilkan banner: **“Peta ini menampilkan lokasi yang dicatat saat pendaftaran dan alamat rumah yang dipilih penyewa. Peta bukan pelacakan motor real-time.”**

Jika koordinat belum ada, tampilkan `Belum ada lokasi`; jangan menempatkan marker di pusat kota sebagai fallback.

## 5. Privasi peta

- Peta detail hanya tersedia bagi role yang berwenang.
- Penyewa hanya dapat melihat titik miliknya sendiri, bukan peta seluruh pelanggan.
- API peta harus memeriksa role di server sebelum mendekripsi lokasi.
- API respons lokasi menggunakan `Cache-Control: private, no-store` dan tidak boleh di-cache CDN/browser.
- Jangan menaruh koordinat/address di query string, URL, HTML attribute, browser localStorage, analytics, atau console log.
- Hindari reverse-geocoding eksternal. Jika tile peta pihak ketiga digunakan, dokumentasikan bahwa permintaan tile dapat mengungkap area peta yang sedang dilihat kepada penyedia tile.
- Pertimbangkan agar petugas biasa hanya melihat lokasi yang diperlukan; akses koordinat rumah presisi dapat dibatasi untuk admin.

## 6. Validasi koordinat

- Latitude harus berada pada rentang `-90..90`, longitude `-180..180`.
- Tolak `NaN`, `Infinity`, nilai kosong, dan string tidak numerik.
- Simpan koordinat dengan presisi yang memadai untuk pemetaan, tetapi jangan tampilkan lebih presisi dari kebutuhan operasional.
- `accuracy_m` harus berupa angka positif dan memiliki batas maksimum yang masuk akal; bila akurasi sangat buruk, minta penyewa mengambil ulang atau memilih pin manual.
- Simpan waktu pengambilan dan waktu penerimaan server terpisah bila diperlukan.
- Jangan gunakan alamat IP sebagai pengganti GPS.

## 7. Browser Geolocation

- Wajib dijalankan melalui HTTPS dalam production.
- Minta izin setelah tindakan pengguna; jelaskan tujuan, penggunaan, dan siapa yang dapat melihat data.
- Opsi `enableHighAccuracy` dapat diminta untuk lokasi pendaftaran/rumah, tetapi jangan menjanjikan akurasi tertentu.
- Tampilkan `coords.accuracy` karena nilai akurasi disediakan oleh browser.
- Gunakan timeout yang wajar dan sediakan error message untuk `PERMISSION_DENIED`, `POSITION_UNAVAILABLE`, dan `TIMEOUT`.
- Simpan lokasi hanya setelah pengguna menyetujui ringkasan dan mengirim formulir.

## 8. Contoh copy UI

**Lokasi pendaftaran**

> MotoGuard meminta satu titik lokasi perangkat saat pendaftaran untuk membantu admin mengenali lokasi pengajuan. Lokasi tidak akan dipantau terus-menerus. Anda dapat menggunakan pin manual bila tidak ingin memberikan izin lokasi browser.

**Titik rumah**

> Pilih titik alamat rumah/domisili Anda saat ini. Titik ini akan terlihat oleh admin rental untuk keperluan administrasi penyewaan. Pastikan marker berada di lokasi yang benar. Titik ini belum dianggap terverifikasi sebelum diperiksa petugas.

**Banner admin**

> Peta lokasi penyewa — menampilkan lokasi pendaftaran dan titik rumah yang dicatat. MotoGuard tidak melacak posisi motor secara real-time.
