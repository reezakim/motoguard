<?php

declare(strict_types=1);
/**
 * Paginasi server-side konsisten yang mempertahankan query parameter filter aktif.
 *
 * @var string $basePath
 * @var array<string, string> $queryParams
 * @var int $page
 * @var int $totalPages
 * @var int $totalItems
 */
if ($totalPages <= 1) {
    return;
}
$pageUrl = static function (int $p) use ($basePath, $queryParams): string {
    $params = array_filter($queryParams + ['page' => (string) $p], static fn(string $v): bool => $v !== '');

    return $basePath . '?' . http_build_query($params);
};
?>
<nav class="btn-row" aria-label="Navigasi halaman" style="margin-top:12px;align-items:center;justify-content:space-between">
  <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $totalItems ?> data)</span>
  <div class="btn-row">
    <?php if ($page > 1) { ?>
      <a class="btn btn--sm" href="<?= e($pageUrl($page - 1)) ?>">Sebelumnya</a>
    <?php } else { ?>
      <span class="btn btn--sm" aria-disabled="true" style="opacity:.45">Sebelumnya</span>
    <?php } ?>
    <?php if ($page < $totalPages) { ?>
      <a class="btn btn--sm" href="<?= e($pageUrl($page + 1)) ?>">Berikutnya</a>
    <?php } else { ?>
      <span class="btn btn--sm" aria-disabled="true" style="opacity:.45">Berikutnya</span>
    <?php } ?>
  </div>
</nav>
