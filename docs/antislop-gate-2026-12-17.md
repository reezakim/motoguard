# Delivery Gate antislop: penerapan DESIGN.md (2026-12-17)

Mode: during. Design Read: dashboard operasional untuk admin rental motor di Bandung, nuansa meja teller garasi, ENERGY 1 / RHYTHM 2 / MOTION 1 (dari DESIGN.md).

Status: semua lulus kecuali R-35 (sebagian, lihat di bawah).

## Hard Gate
- R-02 LULUS: tidak ada em dash di teks UI templates, JS, dan pesan PHP (grep; sisa hanya di komentar).
- R-03 LULUS: 8 halaman admin dan 4 halaman portal tanpa scroll horizontal di 375px dan 1366px.
- R-17 LULUS: angka dashboard berasal dari query DB.
- R-18 LULUS: tidak ada testimoni.
- R-23 LULUS: tidak membuat logo, avatar, atau foto. Merek berupa teks.
- R-24 LULUS: 51 tautan internal dicek, tidak ada yang rusak.
- R-25 LULUS: teks 5,21 sampai 14,60:1; batas kontrol 3,25:1; cincin fokus 4,77:1.
- R-26 LULUS: chip, cari, Filter, Detail, tutup, menu, dan Keluar menghasilkan aksi nyata.
- R-27 LULUS: kosong (dashboard, armada, lokasi), memuat dan gagal (lokasi); halaman lain dirender server.
- R-28 LULUS: tidak ada FAQ.
- R-32 LULUS: menu bisa ditutup dengan Escape, fokus teal terlihat. Penelusuran Tab penuh per halaman tidak diulang.
- R-33 LULUS: perubahan ada di source (diedit sekali, tidak ada script patch di repo).
- R-34 LULUS: hanya satu tema; token mode malam yang tidak terpakai dihapus.
- R-35 SEBAGIAN: navigasi, tautan, filter, detail, pendaftaran penyewa, dan logout diklik di browser. Simpan penyewa/unit/sewa, serahkan, pengembalian, tandai insiden, dan unggah dokumen tidak diklik (markup aksinya tidak diubah; sisi server lulus 200 test).
- R-36 LULUS: tidak ada klaim; kalimat "dipantau di peta" di halaman Sewa dihapus karena tidak benar.
- R-37 LULUS: arah dari DESIGN.md.
- R-38 LULUS: data preview diberi label "Data contoh (mode demo)".
- R-39 LULUS: kontrol native dengan label, lang="id", reduced motion dihormati.
- R-40 LULUS: tidak ada gambar baru; skrip di head memakai defer. Angka performa tidak diukur.

## Purpose-Gate
- R-01 LULUS: tanpa gradien atau glow.
- R-04 LULUS: ikon Tabler yang sudah ada, sesuai isi menu.
- R-06 LULUS: Plus Jakarta Sans (pilihan pemilik), Barlow Condensed hanya plat dan NIK (mirip huruf plat).
- R-07, R-08, R-10, R-13, R-22 LULUS: tidak dipakai.
- R-09 LULUS: hanya label status dan label data contoh.
- R-12 LULUS: bayangan hanya pada elemen di atas peta dan toast.
- R-14 LULUS: kartu armada seragam karena tiap motor setara; item tindakan pertama dibuat lebih besar.
- R-19 LULUS: tidak ada animasi baru.

## Liveliness
- LULUS: dial ditetapkan dan diikuti; fokus per layar (tindakan paling mendesak); satu aksen teal; motif plat nomor.

## Craftsmanship
- LULUS C-1 sampai C-5, R-05, R-11, R-15, R-16, R-20, R-21, R-29, R-30, R-31: alasan keputusan ada di DESIGN.md dan docs/DECISIONS.md.
