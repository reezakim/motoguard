<?php

declare(strict_types=1);
/**
 * @var string $content
 * @var string $title
 * @var string $csrf
 */
$bare ??= false;
$present ??= false;
$active ??= '';
$styles ??= [];
$scripts ??= [];
$classicScripts ??= [];
$bodyClass ??= '';
$sprite = (string) file_get_contents(dirname(__DIR__) . '/public/assets/icons/sprite.svg');
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <title><?= e($title) ?> · MotoGuard</title>
  <link rel="preload" href="/assets/fonts/plus-jakarta-sans-400.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('/assets/css/tokens.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/fonts.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/base.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">
<?php foreach ($classicScripts as $src) { ?>
  <script src="<?= e(asset($src)) ?>" defer></script>
<?php } ?>
<?php foreach ($styles as $href) { ?>
  <link rel="stylesheet" href="<?= e(asset($href)) ?>">
<?php } ?>
</head>
<body class="<?= e(trim(($bare ? 'is-bare ' : 'has-side ') . ($present ? 'is-present ' : '') . $bodyClass)) ?>">
<div class="sprite" aria-hidden="true"><?= str_replace('<svg ', '<svg class="sprite" ', $sprite) ?></div>
<?php if (!$bare) {
    /** @var array<string, array{0: string, 1: string, 2: string}> $nav */
    /** @var array{tersedia: int, disewa: int, bermasalah: int} $summary */
    /** @var array<string, mixed> $user */
    ?>
<a class="sr-only" href="#main">Lewati ke konten</a>
<?php if (($openCritical ?? 0) > 0) { ?><div class="critical-strip" data-critical-strip></div><?php } ?>
<header class="side" data-side>
  <div class="side__top">
    <a class="brand" href="/">MotoGuard</a>
    <button class="btn side__toggle" type="button" data-side-toggle aria-expanded="false" aria-controls="side-menu">Menu</button>
  </div>
  <div class="side__menu" id="side-menu">
    <nav class="nav" aria-label="Navigasi utama">
      <?php foreach ($nav as $key => [$href, $ico, $label]) { ?>
        <a href="<?= e($href) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>>
          <?= icon($ico) ?><span class="label"><?= e($label) ?></span>
          <?php if ($key === 'insiden') { ?><span class="count" data-open-alerts><?= ($openAlerts ?? 0) > 0 ? (int) $openAlerts : '' ?></span><?php } ?>
        </a>
      <?php } ?>
    </nav>
    <div class="side__foot">
      <dl class="summary" aria-label="Ringkasan armada" data-summary>
        <div><dt>Tersedia</dt><dd data-sum="tersedia"><?= $summary['tersedia'] ?></dd></div>
        <div><dt>Disewa</dt><dd data-sum="disewa"><?= $summary['disewa'] ?></dd></div>
        <div class="<?= $summary['bermasalah'] > 0 ? 'is-bad' : '' ?>" data-sum-wrap="bermasalah"><dt>Telat</dt><dd data-sum="bermasalah"><?= $summary['bermasalah'] ?></dd></div>
      </dl>
      <?php if ($demoMode ?? false) { ?><span class="demo-tag">Data contoh (mode demo)</span><?php } ?>
      <span class="clock" data-clock aria-label="Jam WIB">--:--:-- WIB</span>
      <div class="user">
        <a class="name" href="/akun"<?= $active === 'akun' ? ' aria-current="page"' : '' ?> title="Akun dan kata sandi"><?= icon('key', 'icon--sm') ?><?= e($user['name'] ?? '') ?></a>
        <form method="post" action="/logout">
          <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
          <button class="btn btn--text btn--sm" type="submit"><?= icon('logout') ?> Keluar</button>
        </form>
      </div>
    </div>
  </div>
</header>
<?php } ?>
<?= $content ?>
<?php if (!$bare) { ?>
<dialog class="dialog" data-reauth aria-labelledby="reauth-title">
  <form class="form" method="dialog">
    <h2 id="reauth-title">Konfirmasi ulang</h2>
    <p class="muted">Data identitas dan penghapusan hanya bisa dilakukan setelah akun dipastikan masih Anda.</p>
    <p class="notice notice--danger" data-reauth-error hidden role="alert"></p>
    <label class="field"><span class="field__label">Kata sandi</span>
      <input class="input" type="password" name="password" autocomplete="current-password" required></label>
    <label class="field"><span class="field__label">Kode MFA (bila akun memakai MFA)</span>
      <input class="input input--mono" name="mfa_code" inputmode="numeric" autocomplete="one-time-code"></label>
    <div class="btn-row">
      <button class="btn btn--primary" type="submit">Lanjutkan</button>
      <button class="btn btn--text" type="button" data-reauth-cancel>Batal</button>
    </div>
  </form>
</dialog>
<dialog class="dialog dialog--wide" data-bulk-dialog aria-labelledby="bulk-title">
  <form class="form" method="dialog" novalidate>
    <h2 id="bulk-title" data-bulk-title></h2>
    <p class="muted" data-bulk-note></p>
    <ul class="bulk-list" data-bulk-list></ul>
    <label class="field" data-bulk-confirm-field hidden><span class="field__label">Ketik HAPUS untuk melanjutkan</span>
      <input class="input input--mono" name="confirm" autocomplete="off" autocapitalize="characters" spellcheck="false">
      <span class="field__error" data-error-for="confirm" hidden></span></label>
    <p class="notice notice--danger" data-bulk-error hidden role="alert"></p>
    <div class="btn-row" data-bulk-buttons>
      <button class="btn btn--primary" type="submit" data-bulk-go></button>
      <button class="btn btn--text" type="button" data-bulk-cancel>Batal</button>
    </div>
  </form>
</dialog>
<?php } ?>
<div class="toasts" data-toasts role="status" aria-live="polite"></div>
<script type="module" src="<?= e(asset('/assets/js/app.js')) ?>"></script>
<?php if (!$bare) { ?><script type="module" src="<?= e(asset('/assets/js/bulk.js')) ?>"></script><?php } ?>
<?php foreach ($scripts as $src) { ?>
<script type="module" src="<?= e(asset($src)) ?>"></script>
<?php } ?>
</body>
</html>
