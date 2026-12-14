<?php

declare(strict_types=1);
/**
 * @var array<string, mixed> $profile
 * @var array{registration: array<string, mixed>|null, home: array<string, mixed>|null} $locations
 * @var array{name: string, address: string, lat: float, lng: float} $branch
 * @var array<string, mixed> $boot
 */
$reg = $locations['registration'] ?? null;
$home = $locations['home'] ?? null;
$homeAddr = is_array($home['address'] ?? null) ? $home['address'] : [];
?>
<main class="page page--narrow" id="main">
  <div class="page-head">
    <h1>Profil, Dokumen &amp; Lokasi</h1>
    <p class="sub">Kode penyewa <span class="mono"><?= e((string) $profile['code']) ?></span> · Data sensitif dienkripsi dan hanya dapat dilihat petugas rental yang berwenang.</p>
  </div>

  <section class="panel panel__body">
    <h2>Data Identitas</h2>
    <dl class="kv">
      <dt>Email</dt><dd class="mono"><?= e((string) $profile['email']) ?></dd>
      <dt>NIK (tersamar)</dt><dd class="mono"><?= e((string) $profile['nik_masked']) ?></dd>
      <dt>No HP tersamar</dt><dd class="mono"><?= e((string) $profile['phone_masked']) ?></dd>
      <dt>Tanggal lahir</dt><dd class="mono"><?= e((string) $profile['birth_date']) ?></dd>
    </dl>
    <form id="customer-profile-form" data-customer-profile>
      <label class="field">
        <span class="field__label">Nama lengkap</span>
        <input class="input" type="text" name="name" value="<?= e((string) $profile['name']) ?>" required maxlength="120">
      </label>
      <label class="field">
        <span class="field__label">Perbarui nomor HP (kosongkan jika tidak berubah)</span>
        <input class="input mono" type="tel" name="phone" placeholder="08xxxxxxxxxx">
      </label>
      <label class="field">
        <span class="field__label">Masa berlaku SIM C</span>
        <input class="input" type="date" name="sim_valid_until" value="<?= e((string) ($profile['sim_valid_until'] ?? '')) ?>">
      </label>
      <button class="btn btn--primary" type="submit">Simpan profil</button>
      <p class="muted" data-profile-msg></p>
    </form>
  </section>

  <section class="panel panel__body" id="lokasi-pendaftaran">
    <h2>1. Lokasi Pendaftaran (Satu Kali)</h2>
    <p class="muted">MotoGuard meminta satu titik lokasi perangkat saat pendaftaran untuk membantu admin mengenali lokasi pengajuan. Lokasi tidak akan dipantau terus-menerus. Anda dapat menggunakan pin manual bila tidak ingin memberikan izin lokasi browser.</p>
    <?php if ($reg !== null) { ?>
      <p class="notice notice--ok">
        Lokasi pendaftaran telah tercatat pada <span class="mono"><?= e((string) $reg['received_at']) ?> UTC</span>
        (sumber: <span class="mono"><?= e((string) $reg['source']) ?></span><?= $reg['accuracy_m'] !== null ? ', akurasi ±' . e((string) $reg['accuracy_m']) . ' m' : '' ?>, status: <b><?= e((string) $reg['verification_status']) ?></b>).
      </p>
    <?php } else { ?>
      <form id="reg-location-form" data-reg-location>
        <label class="check">
          <input type="checkbox" name="consent" value="1" required>
          Saya menyetujui pencatatan satu titik lokasi pendaftaran ini untuk keperluan verifikasi administrasi rental.
        </label>
        <div class="btn-row" style="margin:12px 0">
          <button type="button" class="btn" data-reg-gps>Ambil lokasi pendaftaran sekarang</button>
          <span class="muted">atau klik peta di bawah untuk memilih pin manual.</span>
        </div>
        <div id="reg-map" style="height:260px;border-radius:8px;overflow:hidden;margin-bottom:10px" aria-label="Peta lokasi pendaftaran"></div>
        <input type="hidden" name="lat" data-reg-lat>
        <input type="hidden" name="lng" data-reg-lng>
        <input type="hidden" name="source" value="map_pin" data-reg-source>
        <input type="hidden" name="accuracy_m" data-reg-acc>
        <input type="hidden" name="captured_at" data-reg-time>
        <p class="muted mono" data-reg-summary>Belum ada titik dipilih.</p>
        <button class="btn btn--primary" type="submit">Simpan lokasi pendaftaran</button>
      </form>
    <?php } ?>
  </section>

  <section class="panel panel__body" id="titik-rumah">
    <h2>2. Alamat &amp; Titik Rumah / Domisili</h2>
    <p class="muted">Pilih titik alamat rumah/domisili Anda saat ini. Titik ini akan terlihat oleh admin rental untuk keperluan administrasi penyewaan. Titik ini belum dianggap terverifikasi sebelum diperiksa petugas.</p>
    <?php if ($home !== null) { ?>
      <p class="notice notice--info">
        Titik rumah terakhir tercatat pada <span class="mono"><?= e((string) $home['received_at']) ?> UTC</span>
        (sumber: <span class="mono"><?= e((string) $home['source']) ?></span>, status: <b><?= e((string) $home['verification_status']) ?></b>). Anda dapat memperbarui alamat/titik rumah di bawah (setiap perubahan dicatat di audit).
      </p>
    <?php } ?>
    <form id="home-location-form" data-home-location>
      <label class="field">
        <span class="field__label">Jalan &amp; Nomor Rumah (domisili saat ini)</span>
        <input class="input" type="text" name="street" value="<?= e((string) ($homeAddr['street'] ?? '')) ?>" required maxlength="200">
      </label>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <label class="field"><span class="field__label">RT / RW</span><input class="input" type="text" name="rt_rw" value="<?= e((string) ($homeAddr['rt_rw'] ?? '')) ?>" maxlength="30"></label>
        <label class="field"><span class="field__label">Kelurahan / Desa</span><input class="input" type="text" name="kelurahan" value="<?= e((string) ($homeAddr['kelurahan'] ?? '')) ?>" maxlength="100"></label>
        <label class="field"><span class="field__label">Kecamatan</span><input class="input" type="text" name="kecamatan" value="<?= e((string) ($homeAddr['kecamatan'] ?? '')) ?>" maxlength="100"></label>
        <label class="field"><span class="field__label">Kota / Kabupaten</span><input class="input" type="text" name="city" value="<?= e((string) ($homeAddr['city'] ?? '')) ?>" required maxlength="100"></label>
        <label class="field"><span class="field__label">Provinsi</span><input class="input" type="text" name="province" value="<?= e((string) ($homeAddr['province'] ?? '')) ?>" maxlength="100"></label>
        <label class="field"><span class="field__label">Kode Pos</span><input class="input mono" type="text" name="postal_code" value="<?= e((string) ($homeAddr['postal_code'] ?? '')) ?>" maxlength="15"></label>
      </div>
      <div class="btn-row" style="margin:12px 0">
        <button type="button" class="btn" data-home-gps>Saya sedang berada di rumah — gunakan lokasi perangkat</button>
        <span class="muted">atau klik/geser pin pada peta secara manual.</span>
      </div>
      <div id="home-map" style="height:280px;border-radius:8px;overflow:hidden;margin-bottom:10px" aria-label="Peta titik rumah"></div>
      <input type="hidden" name="lat" data-home-lat>
      <input type="hidden" name="lng" data-home-lng>
      <input type="hidden" name="source" value="map_pin" data-home-source>
      <input type="hidden" name="accuracy_m" data-home-acc>
      <input type="hidden" name="captured_at" data-home-time>
      <p class="muted mono" data-home-summary>Klik peta untuk memilih titik rumah.</p>
      <label class="check">
        <input type="checkbox" name="consent" value="1" required>
        Saya menyetujui penyimpanan alamat dan titik rumah ini secara terenkripsi untuk administrasi rental.
      </label>
      <label class="check">
        <input type="checkbox" name="home_declaration" value="1" required>
        Saya menyatakan titik ini adalah alamat rumah/domisili saya saat ini.
      </label>
      <button class="btn btn--primary" type="submit" style="margin-top:10px">Simpan titik rumah</button>
    </form>
  </section>
  <section class="panel panel__body" id="dokumen-identitas">
    <h2>3. Unggah Dokumen Identitas (Privat &amp; Terenkripsi)</h2>
    <p class="muted">Unggah foto KTP, SIM C, dan selfie dalam format JPG, PNG, atau WebP (maksimal 5 MB per berkas). Metadata EXIF dihapus otomatis, file dienkripsi di luar webroot publik, dan hanya dapat diperiksa secara manual oleh petugas berwenang.</p>
    <form id="doc-upload-form" data-doc-upload enctype="multipart/form-data">
      <label class="field">
        <span class="field__label">Jenis dokumen</span>
        <select class="input" name="document_type" required>
          <option value="ktp">Foto KTP</option>
          <option value="sim_c">Foto SIM C</option>
          <option value="selfie">Foto Selfie</option>
        </select>
      </label>
      <label class="field">
        <span class="field__label">Berkas gambar (JPG / PNG / WebP, maks 5 MB)</span>
        <input class="input" type="file" name="file" accept="image/jpeg,image/png,image/webp" required>
      </label>
      <label class="check">
        <input type="checkbox" name="consent" value="1" required>
        Saya menyetujui pemrosesan dan penyimpanan terenkripsi dokumen identitas ini hanya untuk verifikasi manual rental.
      </label>
      <button class="btn btn--primary" type="submit" style="margin-top:10px">Unggah dokumen</button>
    </form>
    <div data-doc-list style="margin-top:12px"></div>
  </section>
</main>
<script type="application/json" id="loc-boot"><?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
