<?php

declare(strict_types=1);

/**
 * @var array<string, mixed> $account
 * @var bool $mfa
 * @var bool $changed
 * @var int $minLength
 */
$roles = ['admin' => 'Admin', 'petugas' => 'Petugas'];
?>
<main class="page page--narrow" id="main">
  <div class="page-head">
    <h1>Akun</h1>
    <p class="sub">Akun yang sedang masuk di perangkat ini.</p>
  </div>
  <?php if ($changed) { ?><p class="notice" role="status">Kata sandi sudah diganti. Perangkat lain yang masih masuk dengan akun ini sudah dikeluarkan.</p><?php } ?>

  <section class="panel">
    <div class="panel__head"><h2>Profil</h2></div>
    <dl class="panel__body dl">
      <dt>Nama</dt><dd><?= e((string) ($account['name'] ?? '')) ?></dd>
      <dt>Email</dt><dd><?= e((string) ($account['email'] ?? '')) ?></dd>
      <dt>Peran</dt><dd><?= e($roles[$account['role'] ?? ''] ?? (string) ($account['role'] ?? '')) ?></dd>
      <dt>MFA</dt><dd><?= $mfa ? 'Aktif' : 'Belum aktif' ?></dd>
    </dl>
  </section>

  <section class="panel">
    <div class="panel__head"><h2>Ganti kata sandi</h2></div>
    <form class="panel__body form" data-api="/api/account/password" data-method="POST" data-redirect="/akun?diganti=1" novalidate>
      <input type="text" name="username" value="<?= e((string) ($account['email'] ?? '')) ?>" autocomplete="username" hidden>
      <label class="field"><span class="field__label">Kata sandi sekarang</span>
        <input class="input" type="password" name="current_password" autocomplete="current-password" required>
        <span class="field__error" data-error-for="current_password" hidden></span></label>
      <label class="field"><span class="field__label">Kata sandi baru</span>
        <input class="input" type="password" name="new_password" autocomplete="new-password" minlength="<?= $minLength ?>" required>
        <span class="field__hint">Minimal <?= $minLength ?> karakter. Kalimat pendek yang mudah diingat lebih kuat daripada kata acak yang pendek.</span>
        <span class="field__error" data-error-for="new_password" hidden></span></label>
      <label class="field"><span class="field__label">Ulangi kata sandi baru</span>
        <input class="input" type="password" name="new_password_confirm" autocomplete="new-password" required>
        <span class="field__error" data-error-for="new_password_confirm" hidden></span></label>
      <p class="notice notice--danger" data-form-error hidden role="alert"></p>
      <div class="btn-row"><button class="btn btn--primary" type="submit">Simpan kata sandi</button></div>
      <p class="field__hint">Setelah diganti, perangkat lain yang masih masuk dengan akun ini akan dikeluarkan.</p>
    </form>
  </section>
</main>
