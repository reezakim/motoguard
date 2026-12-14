<?php

declare(strict_types=1);

/**
 * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}> $scenarios
 * @var list<array{id: int, plate: string, model: string, live_state: string, rented: bool}> $units
 */
$n = 0;
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Demo Simulasi (Dev Lokal)</h1>
    <p class="notice notice--warn" role="status"><b>SIMULASI — BUKAN LOKASI NYATA.</b> Halaman ini hanya aktif di lingkungan pengembangan/demo lokal dengan data sintetis. MotoGuard produksi tidak memiliki GPS fisik kendaraan.</p>
    <p class="sub">Picu kejadian simulasi untuk demonstrasi lokal.</p>
  </div>

  <form class="filters" data-demo-form>
    <label class="field">
      <span class="field__label">Unit sasaran</span>
      <select class="select" name="unit_id" data-demo-unit>
        <option value="">Otomatis (unit disewa pertama yang cocok)</option>
        <?php foreach ($units as $u) { ?>
          <option value="<?= $u['id'] ?>"><?= e($u['plate']) ?> · <?= e($u['model']) ?><?= $u['rented'] ? '' : ' (tidak disewa)' ?></option>
        <?php } ?>
      </select>
    </label>
    <p class="muted" data-demo-sim aria-live="polite"></p>
  </form>

  <ol class="scenarios">
    <?php foreach ($scenarios as $code => [$title, $desc, $expect, $ico, $wait]) {
        ++$n; ?>
      <li class="scenario panel<?= $code === 'reset' ? ' scenario--reset' : '' ?>">
        <div class="scenario__head"><?= icon($ico) ?><h2><?= e($title) ?></h2><kbd class="push">Shift+<?= $n ?></kbd></div>
        <p><?= e($desc) ?></p>
        <?php if ($code !== 'reset') { ?><p class="muted">Alert: <b><?= e($expect) ?></b> · muncul <?= e($wait) ?></p><?php } ?>
        <button class="btn<?= $code === 'reset' ? '' : ' btn--primary' ?>" type="button" data-scenario="<?= e($code) ?>"><?= icon($code === 'reset' ? 'refresh' : 'player-play') ?><?= $code === 'reset' ? 'Reset demo' : 'Jalankan' ?></button>
      </li>
    <?php } ?>
  </ol>

  <section class="panel">
    <div class="panel__head"><h2>Riwayat skenario</h2><span class="muted push" data-demo-updated></span></div>
    <div class="table-wrap">
      <table class="table table--compact">
        <thead><tr><th>Waktu</th><th>Skenario</th><th>Unit</th><th>Status</th></tr></thead>
        <tbody data-demo-runs><tr class="skeleton-row"><td colspan="4"></td></tr></tbody>
      </table>
    </div>
  </section>
</main>
