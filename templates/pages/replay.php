<?php

declare(strict_types=1);

/**
 * @var array<string, mixed>|null $unit
 * @var list<array<string, mixed>> $units
 * @var string $to
 * @var int $mins
 * @var array<string, mixed> $boot
 */
?>
<main class="live live--replay" id="main">
  <div class="mapwrap">
    <div class="map" id="map" data-map role="application" aria-label="Peta replay rute"></div>
    <form class="replay-head" method="get" action="/replay">
      <a class="btn btn--sm btn--text" href="/sewa?f=semua"><?= icon('chevron-left', 'icon--sm') ?>Sewa</a>
      <span class="muted">Jejak HP penyewa, bukan motor</span>
      <label><span class="sr-only">Unit</span>
        <select class="select select--sm" name="unit">
          <?php if ($unit === null) { ?><option value="">Pilih unit…</option><?php } ?>
          <?php foreach ($units as $u) { ?><option value="<?= (int) $u['id'] ?>"<?= $unit !== null && (int) $unit['id'] === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['plate'] . ' · ' . $u['model']) ?></option><?php } ?>
        </select></label>
      <noscript><button class="btn btn--sm" type="submit">Tampilkan</button></noscript>
    </form>
    <?php if ($unit !== null) { ?>
      <section class="replay-bar" data-replay data-unit="<?= (int) $unit['id'] ?>" data-to="<?= e($to) ?>" data-mins="<?= $mins ?>" aria-label="Kontrol replay <?= e($unit['plate']) ?>"></section>
    <?php } else { ?>
      <p class="map-status">Pilih unit untuk memutar ulang rutenya.</p>
    <?php } ?>
  </div>
</main>
<script type="application/json" id="boot"><?= json_script($boot) ?></script>
