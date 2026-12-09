---
name: motoguard-ui
description: Arah desain, token, komponen, dan checklist anti "AI slop" untuk UI MotoGuard. Wajib dimuat sebelum menulis/mengubah CSS, template, atau JS tampilan.
---

# MotoGuard UI — "Papan Dispatch Garasi"

**Konsep:** alat kerja lapangan yang dibuat rapi, bukan kokpit sci-fi. Bayangkan papan tulis dispatcher di garasi rental: kertas hangat, tinta hitam, plat nomor, dan warna hanya untuk **status**. Peta adalah pahlawan; UI adalah bingkai tipis di sekitarnya.

Tiga prinsip:
1. **Warna = makna.** Latar & chrome netral hangat. Hijau/biru/kuning/merah hanya muncul untuk status unit & alert. Kalau tidak ada masalah, layar terlihat tenang.
2. **Data lebih dulu.** Angka live pakai mono tabular, rata kanan, satuan kecil abu. Baris padat (36px), bukan kartu besar berisi satu angka.
3. **Lokal & spesifik.** Plat nomor bergaya plat Indonesia (putih, bingkai hitam), istilah petugas rental ("Disewa", "Telat", "Luar zona"), WIB, Rupiah.

## Token
Salin `tokens.css` (di folder skill ini) ke `public/assets/css/tokens.css`. Jangan menulis warna/ukuran hex langsung di CSS lain; selalu `var(--...)`.

Ringkasan: latar `--paper #F3F0E8`, permukaan `--surface #FBFAF6`, tinta `--ink #17150F`. Status: tersedia `#2A7147`, disewa/bergerak `#1F4FD1`, peringatan `#8F5D0E`, bahaya `#C8322B`, kritis `#8E1B16`, nonaktif `#6F6A5D`. Tombol utama = **tinta hitam** dengan teks kertas (bukan biru). Font: IBM Plex Sans (UI), IBM Plex Sans Condensed (judul, angka besar), IBM Plex Mono (plat, koordinat, jam). Skala 12/13/14/16/20/28/40, dasar 14px. Radius 4px (kontrol), 6px (panel), tidak ada yang > 8px kecuali marker bulat. Grid 4px.

## Layout
- **Peta Live**: peta full-bleed. Rail armada kiri 340px (bisa ditutup), panel detail kanan 420px muncul saat unit dipilih, ticker alert melayang kiri-bawah (maks 3 item, sisanya "+n lagi"). Top bar 48px: logo kata "MotoGuard" + ringkasan status sebagai angka berlabel, jam WIB mono, user.
- **Halaman data** (Armada, Penyewa, Sewa, Rekap): judul kiri + aksi utama kanan dalam satu baris, filter di bawahnya, tabel penuh lebar dengan header sticky. Form di panel kanan (drawer) atau halaman 1 kolom maks 640px. Tidak ada grid kartu statistik 4 kotak di atas setiap halaman.
- Mobile (≥360px): peta + bottom sheet daftar unit; tabel jadi daftar baris 2 tingkat.

## Komponen kunci
- **Plat**: `<span class="plate">D 4521 ABC</span>` → latar putih, border 1.5px tinta, radius 3px, Plex Mono 600, uppercase, letter-spacing .04em, padding 1px 6px.
- **Pill status**: titik 8px + label teks; warna dari token status; latar tint 10%. Selalu ada teks, jangan hanya warna.
- **Marker**: SVG 28px: lingkaran putih, cincin 3px warna status, chevron arah (rotate = heading). Parkir = tanpa chevron, titik tengah. Bermasalah = cincin tebal + satu kali animasi ring 2 siklus saat alert muncul (bukan pulse tanpa henti). Terpilih = bayangan tinta 0 0 0 3px.
- **Jejak**: polyline 3px warna status, opacity memudar dari 0 → .6 ke arah motor.
- **Alert**: garis kiri 3px warna severity, ikon, kalimat 1 baris ("D 4521 ABC keluar zona di Padalarang"), jam mono, aksi teks ("Lihat", "Tandai ditangani"). Kritis: strip 3px merah di atas top bar sampai di-ack.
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
| Tema navy/slate gelap + aksen cyan/neon (gaya `legacy/`) | Kertas hangat + tinta; mode malam opsional pakai token `[data-theme=night]` |
| Gradien ungu/biru, teks gradien, glassmorphism, glow, blur latar | Warna datar, garis 1px `--line` |
| Emoji sebagai ikon (🏍️📊⚠️) | Sprite Tabler |
| Inter/Poppins/Space Grotesk default | IBM Plex (Sans/Condensed/Mono) |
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
