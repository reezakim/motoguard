# DESIGN.md: MotoGuard (Arah A, disetujui pemilik 2026-12-17)

Arah visual untuk semua UI. Detail token dan komponen: skill `.claude/skills/motoguard-ui/`. Acuan visual: `docs/design/prototype/*.html` (prototipe yang sudah disetujui).

## Identitas
- **Konsep:** "meja teller garasi". Aplikasi kerja harian 1–2 admin rental motor di Bandung. Tenang, ringan, jelas; yang menonjol hanya plat nomor, status, dan hal yang perlu ditindak.
- **Motif identitas:** plat nomor Indonesia (putih, bingkai hitam 2px, huruf condensed). Plat adalah cara admin mengenali motor, jadi plat tampil di kartu, daftar tindakan, detail sewa, dan peta.
- **Pengguna:** admin di laptop kampus/kantor 1366×768 ke atas; sesekali buka di HP untuk memotret KTP.

## Dial antislop
ENERGY 1 / RHYTHM 2 / MOTION 1.
Design Read: dashboard operasional untuk admin rental motor di Bandung, nuansa meja teller garasi, ringan dan lokal.

## Tipografi
- **Plus Jakarta Sans** (400/500/600/700) untuk semua teks. Alasan: dirancang di Jakarta, ramah, tidak kaku; pemilik menolak IBM Plex karena terasa "kaku/mirip Claude".
- **Barlow Condensed** (600/700) **hanya** untuk plat nomor, NIK/KK di input, dan ID perangkat. Alasan: mirip huruf plat. Jangan dipakai untuk judul.
- Judul halaman 26px/700, judul panel 16–17px/600, isi 14px, keterangan 12–13px. Tanpa huruf kapital semua kecuali di plat.

## Warna
- Dasar: latar `#EEF0EC`, permukaan `#FFFFFF`, garis `#DCE0D9` (1px), teks `#14201D`, teks sekunder `#4C5A54`.
- **Satu aksen** teal `#0F766E` (hover `#0B5F58`): hanya tombol aksi utama dan item terpilih (latar `#E8F1EF`, teks `#0F5F58`).
- Status (selalu bersama teks): disewa `#1D4ED8`, tersedia `#1E6B3A`, telat `#8A4B06`, lokasi terputus/bahaya `#A3201A`. Latar tint: `#FCEBEA` bahaya, `#FBF3E6` telat, `#E6F2EA` sukses.
- Label data contoh/prototipe: teks `#7A4A06` di `#FBEFD9`.

## Tata letak
- Sidebar putih 240px (border kanan 1px) + konten fluid. Di layar < 800px sidebar menumpuk di atas.
- Dashboard: urutan **Perlu tindakan sekarang** (fokus utama, paling atas, item paling mendesak paling besar) + peta mini, lalu Armada (filter berupa chip dengan jumlah, cari, kartu motor ber-foto 4:3).
- Form panjang: dua kolom (alat bantu di kiri, data di kanan), tombol simpan kanan bawah dengan alasan kenapa nonaktif.
- Radius 6px (kontrol/panel), 8px (panel besar), 4px (plat, label). Bayangan tidak dipakai kecuali elemen melayang di atas peta.

## Larangan khusus proyek ini
Tanpa emoji; tanpa gradien/glow/glass; tanpa kartu KPI besar berjajar; tanpa tanda pisah panjang di teks UI; tanpa angka/nama yang tampak asli di seed (beri label data contoh di mode demo); tanpa tombol yang tidak melakukan apa-apa.
