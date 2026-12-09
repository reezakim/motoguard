# PRODUCT — MotoGuard

## Masalah (ringkasan proposal + kuis CT, Kelompok 3)
Rental motor kecil di Bandung: (1) identitas penyewa sulit dipastikan (KTP palsu), (2) pengawasan minim selama sewa, termasuk dipakai ke luar kota tanpa bayar biaya ekstra, (3) motor dibawa kabur/digadaikan sindikat. Pencatatan unit & transaksi masih tersebar (buku/chat) sehingga ketersediaan sulit dicek.

Pengguna: **pemilik/petugas rental** (satu usaha, 1–3 akun). Bukan aplikasi untuk penyewa.

## Aturan inti (dipakai apa adanya, jadi bahan presentasi CT)
- **R1** Sewa hanya jika NIK valid (16 digit, kode wilayah 2 digit pertama = provinsi valid, digit 7–12 = tgl lahir DDMMYY, perempuan DD+40, harus cocok dengan tgl lahir input) **dan** petugas mencentang "foto selfie cocok dengan KTP" (pencocokan wajah = manual, di luar lingkup).
- **R2** Jika NIK/no HP sama dipakai >1 identitas → tandai `perlu_cek_manual`, sewa diblok sampai petugas meloloskan.
- **R3** Penyewa di blacklist tidak boleh menyewa.
- **R4** Motor di luar zona kesepakatan → alert + biaya ekstra **Rp 20.000/jam, dibulatkan ke atas per blok 15 menit** (`ceil(menit/15) × 0,25 × 20.000`).
- **R5** Sinyal GPS hilang > batas (demo 60 dtk, produksi 10 mnt) **atau** lewat jatuh tempo → alert, lalu eskalasi bertingkat (petugas → pemilik).
- **R6** Setiap pelanggaran dicatat sebagai poin risiko penyewa; saat pengembalian skor diperbarui; skor ≥ ambang → saran blacklist.
- Tambahan: **overspeed** > 70 km/j selama ≥3 paket berturut; **ketersediaan**: periode bentrok jika `mulai_baru < akhir_lama AND akhir_baru > mulai_lama` (pengembalian & sewa baru di jam yang sama = tidak bentrok).
- **Pola pelarian** (kuis CT): sinyal hilang + menjauh dari zona + (mendekati/lewat jatuh tempo) → alert `curiga_dicuri`, severity kritis.

## Status
- Unit: `tersedia`, `disewa`, `perawatan`, `nonaktif`.
- Transaksi: `dipesan`, `aktif`, `selesai`, `batal`. Pembayaran: `belum`, `sebagian`, `lunas`.
- Verifikasi penyewa: `belum`, `lolos`, `perlu_cek_manual`, `ditolak`.
- Kondisi live (turunan): `parkir`, `bergerak`, `luar_zona`, `ngebut`, `sinyal_hilang`, `mesin_mati_paksa`, `telat`.

## Fitur (halaman)
1. **Peta Live** `/` — semua motor bergerak mulus, daftar armada, panel detail unit, ticker alert. *Jantung demo.*
2. **Insiden** `/insiden` — daftar alert, detail insiden (kronologi, biaya R4, tombol Hubungi/Matikan mesin/Eskalasi), **replay rute**.
3. **Armada** `/armada` — CRUD unit + pasangkan device.
4. **Penyewa** `/penyewa` — daftar, form daftar + verifikasi R1–R3, skor risiko, blacklist.
5. **Sewa** `/sewa` — buat transaksi (cek bentrok), aktifkan, pengembalian (hitung total + denda + R6).
6. **Ketersediaan** `/ketersediaan` — cari unit kosong di rentang tanggal.
7. **Rekap** `/rekap` — transaksi & pendapatan per periode, pelanggaran per jenis.
8. **Panel Demo** `/demo` — tombol skenario (lihat SIMULATOR.md), hanya jika `DEMO_MODE=true`.

## Cerita demo 5 menit (acuan prioritas)
1. Buka Peta Live: 6 motor bergerak di jalan Bandung, 2 parkir di garasi.
2. Daftarkan penyewa baru → NIK tidak cocok tgl lahir → ditolak R1. Perbaiki → lolos.
3. Buat sewa untuk unit tersedia → muncul di peta, mulai jalan.
4. Klik "Luar zona" → motor keluar ke Padalarang → alert R4, biaya berjalan per 15 mnt.
5. Klik "Curi + cabut aki" → sinyal hilang → alert R5 → `curiga_dicuri` → **Matikan mesin** → posisi terakhir & replay.
6. Pengembalian sewa lain → total + denda, skor risiko naik (R6).

## Kejujuran data (wajib tampil)
Footer & halaman Tentang: "Data lokasi berasal dari simulator yang memakai format protokol tracker asli (OsmAnd). Perangkat sungguhan dapat dipasang tanpa mengubah aplikasi." Semua nama/NIK/plat di seed **fiktif**.

## Di luar lingkup
Pembayaran online, OCR KTP, pencocokan wajah otomatis, kirim WhatsApp sungguhan (cukup tombol `wa.me` link + log), multi-cabang, aplikasi mobile.
