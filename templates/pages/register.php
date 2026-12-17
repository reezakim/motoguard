<?php

declare(strict_types=1);
/**
 * @var string $csrf
 * @var array<string, string> $errors
 * @var array<string, string> $old
 * @var array<string, mixed> $boot
 */
$val = static fn(string $k): string => e($old[$k] ?? '');
?>
<main class="login" id="main">
  <form class="login__form" method="post" action="/register" novalidate style="max-width:560px">
    <h1 class="login__brand">MotoGuard</h1>
    <p class="login__lead">Daftar akun penyewa baru. Setelah mendaftar, Anda dapat mengunggah dokumen (KTP, SIM C, selfie) dan melengkapi lokasi di Portal Penyewa untuk pemeriksaan manual petugas.</p>
    <?php if ($errors !== []) { ?>
      <p class="notice notice--danger" role="alert">Periksa kembali isian yang ditandai di bawah.</p>
    <?php } ?>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <label class="field">
      <span class="field__label">Nama lengkap sesuai KTP</span>
      <input class="input" type="text" name="name" value="<?= $val('name') ?>" required maxlength="120" autofocus>
      <?php if (isset($errors['name'])) { ?><span class="field__err"><?= e($errors['name']) ?></span><?php } ?>
    </label>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <label class="field">
        <span class="field__label">Email</span>
        <input class="input" type="email" name="email" value="<?= $val('email') ?>" autocomplete="email" required>
        <?php if (isset($errors['email'])) { ?><span class="field__err"><?= e($errors['email']) ?></span><?php } ?>
      </label>
      <label class="field">
        <span class="field__label">Nomor HP aktif</span>
        <input class="input mono" type="tel" name="phone" value="<?= $val('phone') ?>" required placeholder="08xxxxxxxxxx">
        <?php if (isset($errors['phone'])) { ?><span class="field__err"><?= e($errors['phone']) ?></span><?php } ?>
      </label>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <label class="field">
        <span class="field__label">Kata sandi (min 10 karakter)</span>
        <input class="input" type="password" name="password" autocomplete="new-password" minlength="10" required>
        <?php if (isset($errors['password'])) { ?><span class="field__err"><?= e($errors['password']) ?></span><?php } ?>
      </label>
      <label class="field">
        <span class="field__label">Konfirmasi kata sandi</span>
        <input class="input" type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required>
        <?php if (isset($errors['password_confirmation'])) { ?><span class="field__err"><?= e($errors['password_confirmation']) ?></span><?php } ?>
      </label>
    </div>

    <label class="field">
      <span class="field__label">NIK (16 digit — hanya disimpan sebagai hash terproteksi &amp; tersamar)</span>
      <input class="input mono" type="text" name="nik" inputmode="numeric" autocomplete="off" required placeholder="16 digit NIK sesuai KTP">
      <?php if (isset($errors['nik'])) { ?><span class="field__err"><?= e($errors['nik']) ?></span><?php } ?>
    </label>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <label class="field">
        <span class="field__label">Tanggal lahir</span>
        <input class="input" type="date" name="birth_date" value="<?= $val('birth_date') ?>" required>
        <?php if (isset($errors['birth_date'])) { ?><span class="field__err"><?= e($errors['birth_date']) ?></span><?php } ?>
      </label>
      <label class="field">
        <span class="field__label">Jenis kelamin</span>
        <select class="input" name="gender" required>
          <option value="">Pilih…</option>
          <option value="L"<?= ($old['gender'] ?? '') === 'L' ? ' selected' : '' ?>>Laki-laki</option>
          <option value="P"<?= ($old['gender'] ?? '') === 'P' ? ' selected' : '' ?>>Perempuan</option>
        </select>
        <?php if (isset($errors['gender'])) { ?><span class="field__err"><?= e($errors['gender']) ?></span><?php } ?>
      </label>
    </div>

    <label class="field">
      <span class="field__label">Alamat domisili saat ini (jalan, nomor rumah, RT/RW)</span>
      <input class="input" type="text" name="address_street" value="<?= $val('address_street') ?>" required maxlength="200" placeholder="mis. Jl. Dipatiukur No. 10">
      <?php if (isset($errors['address_street'])) { ?><span class="field__err"><?= e($errors['address_street']) ?></span><?php } ?>
    </label>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      <label class="field">
        <span class="field__label">Kota / Kabupaten</span>
        <input class="input" type="text" name="address_city" value="<?= $val('address_city') ?>" required maxlength="100" placeholder="mis. Bandung">
        <?php if (isset($errors['address_city'])) { ?><span class="field__err"><?= e($errors['address_city']) ?></span><?php } ?>
      </label>
      <label class="field">
        <span class="field__label">Provinsi (opsional)</span>
        <input class="input" type="text" name="address_province" value="<?= $val('address_province') ?>" maxlength="100" placeholder="mis. Jawa Barat">
      </label>
    </div>

    <fieldset class="field" style="border:1px solid var(--border,#ddd);border-radius:8px;padding:10px;margin:8px 0">
      <legend class="field__label">Titik rumah di peta (opsional saat daftar — dapat dipilih manual atau dilengkapi nanti)</legend>
      <div class="btn-row" style="margin-bottom:8px">
        <button type="button" class="btn btn--sm" data-reg-home-gps>Saya sedang berada di rumah — gunakan lokasi perangkat</button>
        <span class="muted" style="font-size:.82rem">atau klik peta secara manual (izin lokasi tidak diminta otomatis).</span>
      </div>
      <div id="register-home-map" style="height:200px;border-radius:6px;overflow:hidden" aria-label="Peta pilih titik rumah"></div>
      <input type="hidden" name="home_lat" data-reg-home-lat>
      <input type="hidden" name="home_lng" data-reg-home-lng>
      <input type="hidden" name="home_source" value="map_pin" data-reg-home-source>
      <input type="hidden" name="home_accuracy_m" data-reg-home-acc>
      <p class="muted mono" style="font-size:.8rem;margin:6px 0 0" data-reg-home-summary>Belum ada pin dipilih (alamat teks tetap tersimpan).</p>
    </fieldset>

    <label class="field">
      <span class="field__label">Masa berlaku SIM C (opsional saat daftar)</span>
      <input class="input" type="date" name="sim_valid_until" value="<?= $val('sim_valid_until') ?>">
      <?php if (isset($errors['sim_valid_until'])) { ?><span class="field__err"><?= e($errors['sim_valid_until']) ?></span><?php } ?>
    </label>

    <label class="check" style="margin:10px 0">
      <input type="checkbox" name="consent_privacy" value="1" required>
      <span><b>Pemberitahuan Privasi:</b> Saya menyetujui pemrosesan data identitas, alamat, dan dokumen saya secara terenkripsi hanya untuk verifikasi manual &amp; administrasi penyewaan MotoGuard.</span>
    </label>
    <?php if (isset($errors['consent_privacy'])) { ?><p class="field__err"><?= e($errors['consent_privacy']) ?></p><?php } ?>

    <button class="btn btn--primary" type="submit" style="width:100%">Daftar akun penyewa</button>
    <p class="login__foot">Sudah punya akun? <a href="/login">Masuk di sini</a>.</p>
  </form>
</main>
<script type="application/json" id="reg-boot"><?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
