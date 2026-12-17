<?php

declare(strict_types=1);

/**
 * @var array{units: int, renters: int, rentals: int} $counts
 * @var bool $demo
 * @var int $threshold
 */
?>
<main class="page page--narrow" id="main">
  <div class="page-head">
    <h1>Tentang MotoGuard</h1>
    <p class="sub">Sistem administrasi dan operasional rental motor: verifikasi identitas manual, peta lokasi statis penyewa, manajemen armada, transaksi sewa, dan penanganan keterlambatan.</p>
  </div>

  <section class="panel panel__body prose">
    <h2>Kejujuran Data &amp; Ruang Lingkup</h2>
    <?php if ($demo) { ?>
      <p class="notice notice--demo"><b>SIMULASI, BUKAN LOKASI NYATA.</b> Mode demo lokal aktif. Semua data penyewa, NIK, nomor HP, dan transaksi bawaan adalah data sintetis fiktif.</p>
    <?php } ?>
    <ul>
      <li><b>Yang terlacak HP penyewa, bukan motor.</b> Bila penyewa setuju, HP-nya mengirim posisi lewat aplikasi Traccar Client selama masa sewa saja. Tidak ada GPS di motor dan tidak ada kontrol mesin jarak jauh. Bila HP ditinggal atau mati, posisi motor tidak diketahui.</li>
      <li><b>Retensi posisi.</b> Riwayat posisi HP penyewa dihapus 30 hari setelah sewa selesai.</li>
      <li><b>Peta Lokasi Penyewa bersifat statis.</b> Peta itu hanya menampilkan lokasi cabang rental, titik lokasi pendaftaran (one-shot dengan izin penyewa), dan titik rumah yang dipilih/dinyatakan penyewa.</li>
      <li><b>Verifikasi manual.</b> Dokumen KTP, SIM C, dan selfie disimpan terenkripsi di private storage di luar webroot dan diperiksa secara manual oleh petugas berwenang.</li>
      <li><b>Aturan risiko (R1–R3, R6).</b> NIK dan nomor KK disimpan terenkripsi (AES-256-GCM), ditambah HMAC untuk mendeteksi data ganda; di layar tampil tersamar. Skor risiko hanya berasal dari keterlambatan berbasis waktu pengembalian dan catatan petugas yang dapat dibuktikan (ambang saran blacklist: <?= $threshold ?>).</li>
      <li><b>Ringkasan basis data:</b> <?= (int) $counts['units'] ?> unit · <?= (int) $counts['renters'] ?> penyewa · <?= (int) $counts['rentals'] ?> transaksi.</li>
    </ul>
  </section>
</main>
