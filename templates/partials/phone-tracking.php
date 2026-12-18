<?php

declare(strict_types=1);

use MotoGuard\Domain\Places;

/**
 * Pelacakan HP penyewa pada panel detail sewa.
 *
 * @var array<string, mixed> $d     transaksi
 * @var array{id: string, revoked_at: ?string, last_seen_at: ?string} $phone
 * @var array<string, mixed>|null $position baris unit_live
 * @var array{url: string, qr: string, whatsapp: string}|null $setup  hanya saat pelacakan berjalan
 * @var int|null $todayMins menit sejak 00:00 WIB, ada bila peta mini dipakai
 * @var array<string, mixed>|null $boot
 */
?>
<section class="track" aria-labelledby="track-title">
  <h3 id="track-title">Pelacakan HP penyewa</h3>
  <?php if ($setup === null) { ?>
    <p class="notice"><b>Pelacakan dihentikan</b><?= $phone['revoked_at'] !== null ? ' ' . e(wib($phone['revoked_at'], 'd/m H:i')) . ' WIB' : '' ?>. Kiriman posisi dari HP ini sekarang ditolak. Sarankan penyewa menghapus aplikasi Traccar Client.</p>
  <?php } else { ?>
    <p class="field__hint">Yang terlacak adalah HP penyewa, bukan motor. Bila HP ditinggal, dimatikan, atau tanpa internet, posisi motor tidak diketahui.</p>
    <?php if ($position !== null && $position['lat'] !== null && $position['recorded_at'] !== null) { ?>
      <p><b>Posisi terakhir HP:</b> <?= e(Places::describe((float) $position['lat'], (float) $position['lng'])) ?>, <span class="mono"><?= e(wib($position['recorded_at'], 'd/m H:i')) ?></span> WIB<?= $position['battery'] !== null ? ', baterai ' . (int) $position['battery'] . '%' : '' ?>.
        <a href="/replay?unit=<?= (int) $d['unit_id'] ?>&amp;mins=60">Buka peta penuh</a></p>
      <?php if (isset($todayMins, $boot)) { ?>
      <div class="seg" role="tablist" aria-label="Tampilan peta" data-map-tabs>
        <button class="seg__btn" type="button" role="tab" aria-selected="true" data-view="last">Posisi terakhir</button>
        <button class="seg__btn" type="button" role="tab" aria-selected="false" data-view="route">Rute hari ini</button>
      </div>
      <div class="minimap" data-minimap data-unit="<?= (int) $d['unit_id'] ?>" data-mins="<?= (int) $todayMins ?>" data-lat="<?= e((string) $position['lat']) ?>" data-lng="<?= e((string) $position['lng']) ?>" role="application" aria-label="Peta posisi HP penyewa"></div>
      <p class="field__hint" data-map-note hidden role="status"></p>
      <script type="application/json" id="boot"><?= json_script($boot) ?></script>
      <?php } ?>
    <?php } else { ?>
      <p><b>Belum ada posisi masuk.</b> Muat ulang halaman setelah HP penyewa dipasang.</p>
    <?php } ?>
    <details<?= $phone['last_seen_at'] === null ? ' open' : '' ?>>
      <summary>Pasang di HP penyewa</summary>
      <div class="track__setup">
        <?= $setup['qr'] ?>
        <dl class="dl">
          <dt>Server URL</dt><dd class="mono"><?= e($setup['url']) ?></dd>
          <dt>Device identifier</dt><dd class="mono"><?= e($phone['id']) ?></dd>
        </dl>
      </div>
      <ol class="steps">
        <li>Pasang aplikasi <b>Traccar Client</b> dari Play Store atau App Store.</li>
        <li>Isi <b>Device identifier</b> dan <b>Server URL</b> persis seperti di atas.</li>
        <li>Akurasi <b>High</b>, interval <b>30</b> detik, heartbeat <b>300</b> detik (agar tetap melapor saat HP diam), lalu nyalakan layanan.</li>
        <li>Izinkan lokasi <b>Selalu</b> (Allow all the time).</li>
        <li>Matikan optimasi baterai untuk Traccar Client.</li>
      </ol>
      <a class="btn" href="<?= e($setup['whatsapp']) ?>" target="_blank" rel="noopener noreferrer">Kirim ke WhatsApp</a>
    </details>
  <?php } ?>
</section>
