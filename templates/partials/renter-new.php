<?php

declare(strict_types=1);
/** @var bool $canDocs boleh menyimpan foto KTP sebagai lampiran */
?>
<div class="page-head">
  <h1>Daftarkan penyewa</h1>
  <a class="btn" href="/penyewa"><?= icon('chevron-left') ?>Daftar penyewa</a>
  <p class="sub">Scan KTP mengisi formulir. Cocokkan lagi dengan KTP asli sebelum menyimpan.</p>
</div>
<div class="entry">
  <section class="panel" data-scan>
    <div class="panel__head"><h2>Scan KTP</h2></div>
    <div class="panel__body scan">
      <p class="muted">Foto dibaca di perangkat ini dan tidak dikirim ke layanan lain.</p>
      <div class="scan__stage" data-scan-stage hidden>
        <video data-scan-video playsinline muted></video>
        <span class="scan__frame" aria-hidden="true"></span>
      </div>
      <canvas class="scan__preview" data-scan-preview role="img" aria-label="Foto KTP yang dibaca" hidden></canvas>
      <div class="btn-row">
        <button class="btn btn--primary" type="button" data-scan-open><?= icon('camera') ?>Scan KTP</button>
        <button class="btn btn--primary" type="button" data-scan-shoot hidden><?= icon('camera') ?>Ambil foto</button>
        <button class="btn" type="button" data-scan-retry hidden><?= icon('refresh') ?>Ulangi</button>
        <button class="btn btn--text" type="button" data-scan-cancel hidden>Tutup kamera</button>
      </div>
      <label class="field"><span class="field__label">Foto dengan kamera HP</span>
        <input class="input" type="file" accept="image/*" capture="environment" data-scan-file></label>
      <label class="field"><span class="field__label">Atau unggah berkas foto KTP</span>
        <input class="input" type="file" accept="image/jpeg,image/png,image/webp" data-scan-file></label>
      <div class="scan__progress" data-scan-progress hidden>
        <span data-scan-status></span>
        <progress max="1" value="0" aria-label="Progres pembacaan KTP"></progress>
      </div>
      <p class="notice" data-scan-message role="status" hidden></p>
      <?php if ($canDocs) { ?>
      <label class="check" data-scan-keep hidden><input type="checkbox">Simpan sebagai lampiran (foto KTP disimpan terenkripsi)</label>
      <?php } ?>
    </div>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Data penyewa</h2></div>
    <form class="panel__body form" id="renter-form" data-api="/api/renters" data-method="POST" data-redirect="/penyewa?id={id}" data-toast="Penyewa terdaftar" novalidate>
      <p class="notice notice--danger" data-form-error hidden role="alert"></p>
      <div class="form-grid">
        <label class="field span-2"><span class="field__label">Nama lengkap (sesuai KTP)</span>
          <input class="input" name="name" autocomplete="off" required autofocus>
          <span class="field__error" data-error-for="name" hidden></span></label>
        <label class="field span-2"><span class="field__label">NIK</span>
          <input class="input input--mono" name="nik" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="16 digit" required>
          <span class="field__hint">Disimpan terenkripsi. Di layar tampil tersamar.</span>
          <span class="field__error" data-error-for="nik" hidden></span></label>
        <label class="field span-2"><span class="field__label">Nomor KK (opsional)</span>
          <input class="input input--mono" name="kk" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="16 digit">
          <span class="field__error" data-error-for="kk" hidden></span></label>
        <label class="field"><span class="field__label">Tanggal lahir</span>
          <input class="input" type="date" name="birth_date" required>
          <span class="field__error" data-error-for="birth_date" hidden></span></label>
        <fieldset class="field"><legend class="field__label">Jenis kelamin</legend>
          <div class="btn-row">
            <label class="check"><input type="radio" name="gender" value="L" required>Laki-laki</label>
            <label class="check"><input type="radio" name="gender" value="P">Perempuan</label>
          </div>
          <span class="field__error" data-error-for="gender" hidden></span></fieldset>
        <?php $ktpValues = [];
include __DIR__ . '/ktp-fields.php'; ?>
        <label class="field"><span class="field__label">No HP / WhatsApp</span>
          <input class="input" name="phone" inputmode="tel" autocomplete="off" placeholder="0812…" required>
          <span class="field__error" data-error-for="phone" hidden></span></label>
        <label class="field"><span class="field__label">SIM C berlaku s.d.</span>
          <input class="input" type="date" name="sim_valid_until">
          <span class="field__error" data-error-for="sim_valid_until" hidden></span></label>
        <div class="field span-2">
          <label class="check"><input type="checkbox" name="selfie">Saya sudah mencocokkan wajah dengan KTP</label>
          <span class="field__error" data-error-for="selfie" hidden></span>
        </div>
      </div>

      <section class="verify" aria-live="polite" data-verify>
        <div class="verify__result"><h3>Hasil verifikasi</h3><span class="pill pill--off" data-verify-result>Belum lengkap</span></div>
        <div data-verify-rules><p class="muted">Isi NIK, tanggal lahir, jenis kelamin, dan no HP. Cek R1–R3 berjalan otomatis.</p></div>
      </section>

      <div class="entry__save">
        <span class="muted" data-save-reason>Centang pencocokan wajah untuk menyimpan.</span>
        <a class="btn btn--text" href="/penyewa">Batal</a>
        <button class="btn btn--primary" type="submit">Simpan penyewa</button>
      </div>
    </form>
  </section>
</div>
