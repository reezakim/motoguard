<?php

declare(strict_types=1);
/**
 * Layout terpisah khusus Portal Penyewa — tanpa kontrol, sidebar, atau ringkasan admin.
 *
 * @var string $content
 * @var string $title
 * @var string $csrf
 * @var string $active
 * @var array<string, array{0: string, 1: string, 2: string}> $nav
 * @var array<string, mixed>|null $user
 */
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
  <title><?= e($title) ?> · Portal Penyewa MotoGuard</title>
  <link rel="preload" href="/assets/fonts/plus-jakarta-sans-400.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/fonts.css">
  <link rel="stylesheet" href="/assets/css/base.css">
  <link rel="stylesheet" href="/assets/css/app.css">
<?php foreach ($classicScripts as $src) { ?>
  <script src="<?= e($src) ?>" defer></script>
<?php } ?>
<?php foreach ($styles as $href) { ?>
  <link rel="stylesheet" href="<?= e($href) ?>">
<?php } ?>
</head>
<body class="<?= e(trim('is-customer ' . $bodyClass)) ?>">
<div class="sprite" aria-hidden="true"><?= str_replace('<svg ', '<svg class="sprite" ', $sprite) ?></div>
<a class="sr-only" href="#main">Lewati ke konten</a>
<header class="topbar">
  <a class="brand" href="/customer">MotoGuard <span class="muted">Penyewa</span></a>
  <nav class="nav" aria-label="Navigasi portal penyewa">
    <?php foreach ($nav as $key => [$href, $ico, $label]) { ?>
      <a href="<?= e($href) ?>" title="<?= e($label) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>>
        <?= icon($ico) ?><span class="label"><?= e($label) ?></span>
      </a>
    <?php } ?>
  </nav>
  <span class="topbar__spacer"></span>
  <div class="user">
    <span class="name"><?= e((string) ($user['name'] ?? '')) ?></span>
    <form method="post" action="/logout">
      <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
      <button class="btn btn--text btn--sm" type="submit" title="Keluar"><?= icon('logout') ?><span class="sr-only">Keluar</span></button>
    </form>
  </div>
</header>
<?= $content ?>
<div class="toasts" data-toasts role="status" aria-live="polite"></div>
<script type="module" src="/assets/js/app.js"></script>
<?php foreach ($scripts as $src) { ?>
<script type="module" src="<?= e($src) ?>"></script>
<?php } ?>
</body>
</html>
