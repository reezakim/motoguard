<?php

declare(strict_types=1);
/**
 * Halaman Admin: Peta Lokasi Penyewa: cabang rental, lokasi pendaftaran, titik rumah, dan posisi
 * terakhir HP penyewa (Traccar Client) untuk sewa aktif yang dilacak.
 *
 * @var array<string, mixed> $boot
 */
?>
<main class="live" id="main">
  <aside class="rail" aria-label="Filter dan daftar lokasi penyewa">
    <div class="rail__head">
      <h1 class="rail__title">Peta Lokasi Penyewa</h1>
      <p class="notice rail__note">
        Lokasi pendaftaran, titik rumah, dan posisi terakhir <b>HP penyewa</b> yang sewanya aktif dan setuju dilacak. Yang terlacak HP, bukan motornya.
      </p>
      <label class="rail__search">
        <span class="sr-only">Cari nama atau kode penyewa</span>
        <?= icon('search') ?><input class="input" type="search" placeholder="Cari nama / kode penyewa" data-loc-search autocomplete="off">
      </label>
      <div class="chips" role="group" aria-label="Filter status penyewa" data-loc-status>
        <button type="button" class="chip" aria-pressed="true" data-status="semua">Semua</button>
        <button type="button" class="chip" aria-pressed="false" data-status="aktif">Sewa aktif</button>
        <button type="button" class="chip" aria-pressed="false" data-status="menunggu">Menunggu verifikasi</button>
      </div>
      <div class="chips" role="group" aria-label="Filter jenis lokasi" data-loc-type>
        <button type="button" class="chip" aria-pressed="true" data-type="semua">Semua titik</button>
        <button type="button" class="chip" aria-pressed="false" data-type="registration">Lokasi pendaftaran</button>
        <button type="button" class="chip" aria-pressed="false" data-type="home">Titik rumah</button>
        <button type="button" class="chip" aria-pressed="false" data-type="phone">Posisi HP</button>
      </div>
    </div>
    <ol class="fleet" data-loc-list></ol>
    <div class="rail__empty muted" data-loc-loading role="status"><span class="sr-only">Memuat lokasi penyewa...</span><span class="skeleton-line"></span><span class="skeleton-line"></span><span class="skeleton-line"></span></div>
    <p class="rail__empty muted" data-loc-empty hidden>Belum ada lokasi penyewa yang cocok dengan filter.</p>
  </aside>
  <div class="mapwrap">
    <div class="map is-osm" id="admin-location-map" data-loc-map role="application" aria-label="Peta lokasi penyewa dan cabang rental"></div>
    <aside class="detail panel" data-loc-detail hidden aria-label="Detail titik lokasi"></aside>
  </div>
</main>
<script type="application/json" id="loc-boot"><?= json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
