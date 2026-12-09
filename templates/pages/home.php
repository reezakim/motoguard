<?php

declare(strict_types=1);
/** @var array<string, mixed> $boot */
?>
<main class="live" id="main">
  <aside class="rail" data-rail aria-label="Daftar armada">
    <div class="rail__head">
      <label class="rail__search">
        <span class="sr-only">Cari plat atau penyewa</span>
        <?= icon('search') ?><input class="input" type="search" placeholder="Cari plat / penyewa" data-fleet-search autocomplete="off">
      </label>
      <div class="chips" role="group" aria-label="Filter status" data-fleet-filter>
        <button type="button" class="chip" aria-pressed="true" data-f="semua">Semua <b data-fc="semua">0</b></button>
        <button type="button" class="chip" aria-pressed="false" data-f="bergerak">Bergerak <b data-fc="bergerak">0</b></button>
        <button type="button" class="chip" aria-pressed="false" data-f="parkir">Parkir <b data-fc="parkir">0</b></button>
        <button type="button" class="chip chip--bad" aria-pressed="false" data-f="masalah">Bermasalah <b data-fc="masalah">0</b></button>
      </div>
    </div>
    <ol class="fleet" data-fleet aria-live="off">
      <?php for ($i = 0; $i < 6; ++$i) { ?><li class="fleet__row is-skeleton" aria-hidden="true"><span></span><span></span></li><?php } ?>
    </ol>
    <p class="rail__empty muted" data-fleet-empty hidden>Tidak ada unit yang cocok dengan filter.</p>
  </aside>
  <div class="mapwrap">
    <div class="map" id="map" data-map role="application" aria-label="Peta posisi motor"></div>
    <button class="btn btn--icon map-btn map-btn--rail" type="button" data-rail-toggle aria-expanded="true" title="Tutup/buka daftar armada">
      <?= icon('layout-sidebar-left-collapse') ?><span class="sr-only">Daftar armada</span>
    </button>
    <p class="map-status" data-map-status>Menunggu sinyal pertama…</p>
    <section class="ticker" data-ticker aria-label="Alert terbaru" aria-live="polite"></section>
    <aside class="detail" data-detail hidden aria-label="Detail unit"></aside>
  </div>
</main>
<script type="application/json" id="boot"><?= json_script($boot) ?></script>
