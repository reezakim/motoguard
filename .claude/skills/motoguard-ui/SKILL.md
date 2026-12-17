---
name: motoguard-ui
description: Arah desain, token, komponen, dan checklist anti "AI slop" untuk UI MotoGuard. Wajib dimuat sebelum menulis/mengubah CSS, template, atau JS tampilan.
---

# MotoGuard UI: "Meja Teller Garasi" (Arah A)

Arah resmi ada di `docs/DESIGN.md` (disetujui pemilik 2026-12-17). Bila berbeda dengan skill ini, DESIGN.md yang berlaku.

Tiga prinsip:
1. **Tenang, ringan, jelas.** Yang menonjol hanya plat nomor, status, dan hal yang perlu ditindak.
2. **Satu aksen** teal, hanya untuk aksi utama dan item terpilih. Warna status selalu disertai teks.
3. **Lokal & spesifik.** Plat nomor bergaya plat Indonesia, istilah petugas rental, WIB, Rupiah.

## Token
`public/assets/css/tokens.css` (salinan di folder skill). Jangan menulis hex di CSS lain; selalu `var(--...)`.
Font: **Plus Jakarta Sans** untuk semua teks; **Barlow Condensed** hanya untuk plat, NIK/KK di input, dan ID perangkat. Radius 6px (kontrol/panel), 8px (panel besar), 4px (plat, label). Judul halaman 26px/700, judul panel 16-17px/600, isi 14px.
CSP `style-src 'self'`: **jangan pakai atribut `style=`** di template atau innerHTML, browser memblokirnya. Pakai kelas.

## Layout
- Sidebar putih 240px + konten fluid. Di bawah 800px sidebar menumpuk di atas dengan tombol "Menu".
- Dashboard: "Perlu tindakan sekarang" paling atas (item pertama paling besar), lalu Armada (chip status dengan jumlah, cari, kartu motor).
- Halaman data: judul kiri + aksi utama kanan, filter di bawahnya, tabel; detail/form di panel kanan.
- Tanpa kartu KPI besar berjajar, tanpa huruf kapital semua kecuali plat, bayangan hanya untuk elemen melayang di atas peta.

## Komponen kunci
- **Plat**: `<span class="plate">D 4521 ABC</span>` → latar putih, border 2px tinta, radius 4px, Barlow Condensed 700, uppercase, letter-spacing .04em, padding 1px 6px.
- **Pill status**: titik 8px + label teks; warna dari token status; latar tint 10%. Selalu ada teks, jangan hanya warna.
- **Marker**: SVG 28px: lingkaran putih, cincin 3px warna status, chevron arah (rotate = heading). Parkir = tanpa chevron, titik tengah. Bermasalah = cincin tebal + satu kali animasi ring 2 siklus saat alert muncul (bukan pulse tanpa henti). Terpilih = bayangan tinta 0 0 0 3px.
- **Jejak**: polyline 3px warna status, opacity memudar dari 0 → .6 ke arah motor.
- **Alert**: border penuh warna severity (tint untuk bahaya), ikon, kalimat 1 baris ("D 4521 ABC keluar zona di Padalarang"), jam tabular, aksi teks ("Lihat", "Tandai ditangani"). Kritis: strip 3px merah di atas top bar sampai di-ack.
- **Angka live**: `font-variant-numeric: tabular-nums`, satuan `<small>` abu (`42 <small>km/j</small>`), relatif waktu "3 dtk lalu" berubah tiap detik tanpa layout shift.
- **Tombol berbahaya** (Matikan mesin): outline merah, konfirmasi dengan mengetik plat. Tidak pernah tombol merah solid besar di layar utama.
- **Ikon**: Tabler Icons outline, stroke 1.5, 18px, via sprite `<svg><use href="#i-name">`. **Tanpa emoji.**

## Gerak
120–180ms `cubic-bezier(.2,.7,.2,1)`. Marker diinterpolasi linear selama interval poll. Panel geser 160ms. Tidak ada bounce, parallax, shimmer, atau animasi angka menghitung naik. Hormati `prefers-reduced-motion`.

## Bahasa
Bahasa Indonesia, kalimat biasa (bukan HURUF BESAR SEMUA kecuali plat). Tombol = kata kerja ("Simpan sewa", "Tandai kembali", "Matikan mesin"). Angka `id-ID`: "Rp 65.000", "14:32 WIB", "2,4 km". Pesan error menjelaskan cara memperbaiki: "NIK harus 16 digit, sekarang 15."

## Larangan (anti AI slop) → gantinya
| Jangan | Lakukan |
|---|---|
| Tema navy/slate gelap + aksen cyan/neon (gaya `legacy/`) | Latar terang netral + satu aksen teal |
| Gradien ungu/biru, teks gradien, glassmorphism, glow, blur latar | Warna datar, garis 1px `--line` |
| Emoji sebagai ikon (🏍️📊⚠️) | Sprite Tabler |
| Font default tanpa alasan | Plus Jakarta Sans + Barlow Condensed (plat) |
| Kartu di dalam kartu, semua `rounded-2xl shadow-xl` | Panel datar, radius ≤ 6px, bayangan hanya untuk elemen melayang di atas peta |
| 4 kartu KPI raksasa di atas tiap halaman | Ringkasan angka sebaris di top bar / header tabel |
| Angka palsu dekoratif ("IoT Mesh 99.8%", "SPK Engine v4.2 READY") | Hanya angka yang berasal dari DB/perangkat |
| Label HURUF BESAR + letter-spacing di mana-mana | Sentence case; caps kecil hanya untuk header kolom tabel (11px, .06em) |
| Badge warna-warni tanpa arti | Warna hanya dari 5 token status |
| Placeholder "Lorem", "John Doe", ikon avatar generik | Data seed lokal fiktif yang masuk akal (nama Sunda/Indonesia) |
| Ilustrasi/hero/landing page | Langsung ke halaman kerja setelah login |
| Spinner di tengah layar kosong | Skeleton baris tabel / "Menunggu sinyal pertama…" |

## Checklist QA (jalankan di akhir S2 dan S5, centang di PROGRESS.md)
- [ ] `grep -rnE "#[0-9a-fA-F]{3,6}" public/assets/css --include=*.css | grep -v tokens.css` kosong.
- [ ] `grep -rnP "[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]" templates public` kosong (tidak ada emoji).
- [ ] Tidak ada `linear-gradient`, `backdrop-filter`, `box-shadow` dengan warna berwarna.
- [ ] Kontras teks ≥ 4.5:1 (semua token status & ink-3 sudah ≥ 4.5:1 di atas --paper; jangan pakai warna lain untuk teks).
- [ ] Setiap status punya teks + ikon, bukan hanya warna.
- [ ] Fokus keyboard terlihat di semua elemen interaktif.
- [ ] Layar 1366×768 (laptop kampus/proyektor): peta ≥ 60% lebar, tidak ada scroll horizontal.
- [ ] Empty, loading, error state ada di setiap halaman.
- [ ] Jika tersedia Playwright/browser tool: ambil screenshot `/`, `/insiden`, `/penyewa` dan nilai sendiri terhadap tabel larangan.
