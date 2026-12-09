<?php

declare(strict_types=1);
/**
 * @var string $csrf
 * @var string|null $error
 * @var string $email
 */
?>
<main class="login">
  <form class="login__form" method="post" action="/login" novalidate>
    <h1 class="login__brand">MotoGuard</h1>
    <p class="login__lead">Masuk untuk memantau armada rental.</p>
    <?php if ($error !== null) { ?>
      <p class="notice notice--danger" role="alert"><?= e($error) ?></p>
    <?php } ?>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <label class="field">
      <span class="field__label">Email</span>
      <input class="input" type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
    </label>
    <label class="field">
      <span class="field__label">Kata sandi</span>
      <input class="input" type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="btn btn--primary" type="submit">Masuk</button>
    <p class="login__foot">Data lokasi berasal dari simulator berprotokol OsmAnd.</p>
  </form>
</main>
