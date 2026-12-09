<?php

declare(strict_types=1);
/**
 * @var string $content
 * @var string $title
 * @var string $csrf
 */
$bare ??= false;
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e($csrf) ?>">
  <title><?= e($title) ?> — MotoGuard</title>
  <link rel="stylesheet" href="/assets/css/tokens.css">
  <link rel="stylesheet" href="/assets/css/base.css">
</head>
<body class="<?= $bare ? 'is-bare' : '' ?>">
<?= $content ?>
</body>
</html>
