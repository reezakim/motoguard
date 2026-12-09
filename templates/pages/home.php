<?php

declare(strict_types=1);
/**
 * @var array<string, mixed> $user
 * @var string $csrf
 */
?>
<header class="topbar">
  <span class="topbar__brand">MotoGuard</span>
  <span class="topbar__spacer"></span>
  <span class="topbar__user"><?= e($user['name']) ?></span>
  <form method="post" action="/logout">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <button class="btn btn--text" type="submit">Keluar</button>
  </form>
</header>
<main class="page">
  <p class="muted">Peta Live dibangun di sprint S2.</p>
</main>
