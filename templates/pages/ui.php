<?php

declare(strict_types=1);
?>
<main class="page" id="main">
  <div class="page-head"><h1>Komponen UI</h1><span class="sub">Hanya tersedia di APP_ENV=dev. Semua warna dari tokens.css.</span></div>

  <section class="panel"><div class="panel__head"><h2>Tombol</h2></div><div class="panel__body btn-row">
    <button class="btn btn--primary" type="button">Simpan sewa</button>
    <button class="btn" type="button"><?= icon('plus') ?>Tambah unit</button>
    <button class="btn btn--danger" type="button"><?= icon('engine-off') ?>Matikan mesin</button>
    <button class="btn btn--text" type="button">Batal</button>
    <button class="btn btn--sm" type="button">Kecil</button>
    <button class="btn" type="button" disabled>Nonaktif</button>
  </div></section>

  <section class="panel"><div class="panel__head"><h2>Plat &amp; status</h2></div><div class="panel__body btn-row">
    <span class="plate">D 4521 ABC</span>
    <span class="pill pill--ok">Tersedia</span><span class="pill pill--move">Disewa</span>
    <span class="pill pill--warn"><?= icon('gauge') ?>Ngebut</span><span class="pill pill--danger"><?= icon('flag') ?>Luar zona</span>
    <span class="pill pill--critical"><?= icon('engine-off') ?>Mesin dimatikan</span><span class="pill pill--off">Perawatan</span>
    <span class="num">42 <small>km/j</small></span><span class="mono">14:32 WIB</span>
  </div></section>

  <section class="panel"><div class="panel__head"><h2>Form</h2></div><div class="panel__body">
    <form class="form" >
      <div class="form-grid">
        <label class="field"><span class="field__label">Plat nomor</span><input class="input input--mono" value="D 4521 ABC"></label>
        <label class="field"><span class="field__label">Status</span><select class="select"><option>Tersedia</option><option>Perawatan</option></select></label>
        <label class="field span-2"><span class="field__label">NIK</span><input class="input input--mono" aria-invalid="true" value="327301140390001"><span class="field__error">NIK harus 16 digit, sekarang 15.</span></label>
      </div>
      <label class="check"><input type="checkbox"> Foto selfie cocok dengan KTP</label>
      <p class="notice notice--warn">Nomor HP sama dengan penyewa PNY-003. Perlu cek manual.</p>
    </form>
  </div></section>

  <div class="table-wrap"><table class="table">
    <thead><tr><th>Plat</th><th>Model</th><th>Status</th><th class="r">Tarif/hari</th><th></th></tr></thead>
    <tbody>
      <tr><td><span class="plate">D 4521 ABC</span></td><td>Honda Vario 160</td><td><span class="pill pill--move">Disewa</span></td><td class="r"><?= rupiah(100000) ?></td><td class="actions"><button class="btn btn--sm" type="button">Ubah</button></td></tr>
      <tr><td><span class="plate">D 3187 UFK</span></td><td>Honda BeAT</td><td><span class="pill pill--ok">Tersedia</span></td><td class="r"><?= rupiah(75000) ?></td><td class="actions"><button class="btn btn--sm" type="button">Ubah</button></td></tr>
    </tbody>
  </table></div>
  <div class="panel"><div class="empty"><?= icon('motorbike') ?>Belum ada unit. Tambah unit pertama untuk mulai.</div></div>
  <button class="btn" type="button" data-demo-toast>Tampilkan toast</button>
</main>
