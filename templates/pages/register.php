<?php

declare(strict_types=1);
/**
 * @var string $csrf
 * @var array<string, string> $errors
 * @var array<string, string> $old
 */
$val = static fn(string $k): string => e($old[$k] ?? '');
?>
<main class="login" id="main">
  <form class="login__form" method="post" action="/register" novalidate style="max-width:480px">
    <h1 class="login__brand">MotoGuard</h1>
    <p class="login__lead">Daftar akun penyewa rental motor. Data identitas Anda hanya digunakan untuk verifikasi oleh petugas rental.</p>
    <?php if ($errors !== []) { ?>
      <p class="notice notice--danger" role="alert">Periksa kembali isian yang ditandai di bawah.</p>
    <?php } ?>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <label class="field">
      <span class="field__label">Email</span>
      <input class="input" type="email" name="email" value="<?= $val('email') ?>" autocomplete="email" required>
      <?php if (isset($errors['email'])) { ?><span class="field__err"><?= e($errors['email']) ?></span><?php } ?>
    </label>

    <label class="field">
      <span class="field__label">Kata sandi (minimal 10 karakter)</span>
      <input class="input" type="password" name="password" autocomplete="new-password" minlength="10" required>
      <?php if (isset($errors['password'])) { ?><span class="field__err"><?= e($errors['password']) ?></span><?php } ?>
    </label>

    <label class="field">
      <span class="field__label">Nama lengkap sesuai KTP</span>
      <input class="input" type="text" name="name" value="<?= $val('name') ?>" required maxlength="120">
      <?php if (isset($errors['name'])) { ?><span class="field__err"><?= e($errors['name']) ?></span><?php } ?>
    </label>

    <label class="field">
      <span class="field__label">NIK (16 digit, hanya disimpan sebagai hash terproteksi &amp; tersamar)</span>
      <input class="input mono" type="text" name="nik" inputmode="numeric" autocomplete="off" required placeholder="16 digit NIK sesuai KTP">
      <?php if (isset($errors['nik'])) { ?><span class="field__err"><?= e($errors['nik']) ?></span><?php } ?>
    </label>

    <div class="grid-2" style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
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
      <span class="field__label">Nomor HP aktif</span>
      <input class="input mono" type="tel" name="phone" value="<?= $val('phone') ?>" required placeholder="08xxxxxxxxxx">
      <?php if (isset($errors['phone'])) { ?><span class="field__err"><?= e($errors['phone']) ?></span><?php } ?>
    </label>

    <label class="field">
      <span class="field__label">Masa berlaku SIM C (opsional saat daftar)</span>
      <input class="input" type="date" name="sim_valid_until" value="<?= $val('sim_valid_until') ?>">
      <?php if (isset($errors['sim_valid_until'])) { ?><span class="field__err"><?= e($errors['sim_valid_until']) ?></span><?php } ?>
    </label>

    <button class="btn btn--primary" type="submit">Buat akun penyewa</button>
    <p class="login__foot">Sudah punya akun? <a href="/login">Masuk di sini</a>.</p>
  </form>
</main>
