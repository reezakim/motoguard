<?php

declare(strict_types=1);
/**
 * @var string $csrf
 * @var string|null $error
 */
?>
<main class="login" id="main">
  <form class="login__form" method="post" action="/mfa/verify" novalidate>
    <h1 class="login__brand">Verifikasi MFA</h1>
    <p class="login__lead">Masukkan kode 6 digit dari aplikasi autentikator Anda atau salah satu kode pemulihan sekali pakai.</p>
    <?php if ($error !== null) { ?>
      <p class="notice notice--danger" role="alert"><?= e($error) ?></p>
    <?php } ?>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label class="field">
      <span class="field__label">Kode MFA / Kode Pemulihan</span>
      <input class="input mono" type="text" name="code" autocomplete="one-time-code" required autofocus>
    </label>
    <button class="btn btn--primary" type="submit">Verifikasi &amp; Masuk</button>
    <p class="login__foot"><a href="/login">Kembali ke halaman masuk</a></p>
  </form>
</main>
