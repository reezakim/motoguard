<?php

declare(strict_types=1);

/**
 * Halaman saat alamat ingest dibuka di browser (mis. QR dipindai kamera biasa).
 *
 * @var string $serverUrl
 * @var string $deviceId
 */
?>
<main class="login" id="main">
  <div class="login__form">
    <h1 class="login__brand">MotoGuard</h1>
    <p class="login__lead">Alamat ini untuk aplikasi <b>Traccar Client</b>, bukan untuk dibuka di browser.</p>
    <ol class="steps">
      <li>Buka aplikasi Traccar Client.</li>
      <li>Pindai kode QR dari <b>dalam aplikasi</b>, atau isi manual:</li>
    </ol>
    <dl class="dl">
      <dt>Server URL</dt><dd class="mono"><?= e($serverUrl) ?></dd>
      <?php if ($deviceId !== '') { ?><dt>Device identifier</dt><dd class="mono"><?= e($deviceId) ?></dd><?php } ?>
    </dl>
    <p class="field__hint">Akurasi High, interval 30 detik, heartbeat 300 detik, izin lokasi "Selalu", lalu nyalakan layanan.</p>
  </div>
</main>
