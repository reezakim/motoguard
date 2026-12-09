<?php

declare(strict_types=1);

use MotoGuard\Controllers\ApiAlertController as A;
use MotoGuard\Rules\Escalation;

/**
 * @var list<array<string, mixed>> $alerts
 * @var string $state
 * @var string $sev
 * @var array<string, int> $counts
 * @var array<string, mixed>|null $detail
 * @var list<array<string, mixed>> $log
 * @var array<string, mixed> $boot
 */
$sevPill = ['kritis' => 'critical', 'bahaya' => 'danger', 'peringatan' => 'warn', 'info' => 'off'];
$icons = ['geofence_exit' => 'flag', 'geofence_return' => 'map-pin', 'overspeed' => 'gauge', 'signal_lost' => 'antenna-bars-off',
    'signal_back' => 'antenna-bars-5', 'overdue' => 'clock', 'battery_cut' => 'plug-connected-x', 'theft_suspect' => 'alert-triangle',
    'engine_cut' => 'engine-off', 'engine_restore' => 'engine'];
$link = static fn(array $over): string => '/insiden?' . http_build_query(array_filter($over + ['s' => $state, 'sev' => $sev], static fn($v) => $v !== '' && $v !== 'terbuka'));
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Insiden</h1>
    <p class="sub">Alert dari aturan R4–R6, ngebut, dan pola pelarian. Tanpa tanggapan <?= intdiv(\MotoGuard\Support\Env::int('ESCALATE_SEC', 600), 60) ?> menit → otomatis naik ke pemilik.</p>
  </div>
  <div class="filters">
    <nav class="chips" aria-label="Status">
      <a class="chip<?= ($counts['terbuka'] ?? 0) > 0 ? ' chip--bad' : '' ?>" href="<?= e($link(['s' => 'terbuka', 'sev' => ''])) ?>"<?= $state === 'terbuka' && $sev === '' ? ' aria-current="page"' : '' ?>>Terbuka <b><?= (int) ($counts['terbuka'] ?? 0) ?></b></a>
      <a class="chip" href="<?= e($link(['s' => 'semua', 'sev' => ''])) ?>"<?= $state === 'semua' && $sev === '' ? ' aria-current="page"' : '' ?>>Semua <b><?= (int) ($counts['semua'] ?? 0) ?></b></a>
    </nav>
    <nav class="chips" aria-label="Tingkat">
      <?php foreach (A::SEVERITIES as $k => $label) { ?>
        <a class="chip<?= in_array($k, ['kritis', 'bahaya'], true) && ($counts[$k] ?? 0) > 0 ? ' chip--bad' : '' ?>" href="<?= e($link(['sev' => $sev === $k ? '' : $k])) ?>"<?= $sev === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?> <b><?= (int) ($counts[$k] ?? 0) ?></b></a>
      <?php } ?>
    </nav>
  </div>

  <div class="<?= $detail !== null ? 'split' : '' ?>">
    <div class="table-wrap">
      <?php if ($alerts === []) { ?>
        <div class="empty"><?= icon('shield-check') ?><?= $state === 'terbuka' ? 'Tidak ada insiden terbuka. Armada aman.' : 'Belum ada insiden tercatat.' ?></div>
      <?php } else { ?>
      <table class="table">
        <thead><tr><th>Waktu</th><th>Tingkat</th><th>Kejadian</th><th class="hide-split">Penyewa</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($alerts as $a) { ?>
          <tr class="sev-row sev-row--<?= e($a['severity']) ?>"<?= $detail !== null && (int) $detail['id'] === (int) $a['id'] ? ' aria-current="true"' : '' ?>>
            <td class="mono muted"><?= e(wib($a['created_at'], 'd/m H:i')) ?></td>
            <td><span class="pill pill--<?= $sevPill[$a['severity']] ?? 'off' ?>"><?= e(A::SEVERITIES[$a['severity']] ?? $a['severity']) ?></span></td>
            <td><div class="incident"><?= icon($icons[$a['type']] ?? 'alert-circle', 'icon--sm') ?><span><b><?= e(A::TYPES[$a['type']] ?? $a['type']) ?></b> <span class="plate"><?= e($a['plate']) ?></span><br><span class="muted clamp"><?= e($a['message']) ?></span></span></div></td>
            <td class="hide-split"><?= e($a['renter_name'] ?? '—') ?></td>
            <td><?php if ($a['ack_at'] !== null) { ?><span class="pill pill--ok">Ditangani</span><?php } else { ?><span class="muted">Terbuka · <?= e(Escalation::LEVELS[(int) $a['escalation_level']] ?? 'Petugas') ?></span><?php } ?></td>
            <td class="actions"><a class="btn btn--sm" href="<?= e($link(['id' => (int) $a['id']])) ?>">Detail</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php } ?>
    </div>

    <?php if ($detail !== null) {
        $d = $detail;
        $data = is_string($d['data']) ? (json_decode($d['data'], true) ?: []) : []; ?>
    <section class="panel">
      <div class="panel__head"><?= icon($icons[$d['type']] ?? 'alert-circle') ?><h2><?= e(A::TYPES[$d['type']] ?? $d['type']) ?></h2>
        <span class="pill pill--<?= $sevPill[$d['severity']] ?? 'off' ?>"><?= e(A::SEVERITIES[$d['severity']] ?? '') ?></span>
        <a class="btn btn--text btn--sm push" href="<?= e($link([])) ?>" aria-label="Tutup detail"><?= icon('x', 'icon--sm') ?></a></div>
      <div class="panel__body form">
        <p><?= e($d['message']) ?></p>
        <dl class="dl">
          <dt>Unit</dt><dd><span class="plate"><?= e($d['plate']) ?></span> <span class="muted"><?= e($d['model']) ?></span></dd>
          <dt>Waktu</dt><dd class="mono"><?= e(wib($d['created_at'], 'd/m/Y H:i:s')) ?> WIB</dd>
          <?php if ($d['rental_code'] !== null) { ?><dt>Sewa</dt><dd><a class="mono" href="/sewa?id=<?= (int) $d['rental_id'] ?>&amp;f=semua"><?= e($d['rental_code']) ?></a> · <?= e($d['renter_name'] ?? '') ?></dd><?php } ?>
          <dt>Eskalasi</dt><dd>Level <?= (int) $d['escalation_level'] ?> · <?= e(Escalation::LEVELS[(int) $d['escalation_level']] ?? 'Petugas') ?></dd>
          <?php if ($d['ack_at'] !== null) { ?><dt>Ditangani</dt><dd><?= e(wib($d['ack_at'], 'd/m H:i')) ?> oleh <?= e($d['ack_name'] ?? 'sistem') ?></dd><?php } ?>
        </dl>
        <?php if (isset($data['lat']) && $data['lat'] !== null) { ?>
          <div class="mini-map" id="incident-map" data-lat="<?= e((string) $data['lat']) ?>" data-lng="<?= e((string) $data['lng']) ?>" data-unit="<?= (int) $d['unit_id'] ?>" data-at="<?= e($d['created_at']) ?>" data-alert-type="<?= e($d['type']) ?>"></div>
          <div data-replay></div>
        <?php } ?>
        <?php if ($d['ack_at'] === null) { ?>
        <form class="form" data-api="/api/alerts/<?= (int) $d['id'] ?>/ack" data-redirect="reload" data-toast="Insiden ditandai ditangani" novalidate>
          <label class="field"><span class="field__label">Catatan penanganan (opsional)</span>
            <input class="input" name="note" placeholder="mis. Penyewa ditelepon, sedang menuju garasi."></label>
          <div class="btn-row">
            <button class="btn btn--primary" type="submit"><?= icon('check') ?>Tandai ditangani</button>
            <a class="btn" href="<?= e(A::waLink($d)) ?>" target="_blank" rel="noopener" data-wa="<?= (int) $d['id'] ?>"><?= icon('brand-whatsapp') ?>Kirim WA</a>
            <?php if ((int) $d['escalation_level'] < Escalation::MAX_LEVEL) { ?>
              <button class="btn" type="button" data-action="/api/alerts/<?= (int) $d['id'] ?>/escalate" data-confirm="Eskalasi ke pemilik sekarang?" data-redirect="reload" data-toast="Dieskalasi ke pemilik"><?= icon('arrow-up') ?>Eskalasi ke pemilik</button>
            <?php } ?>
          </div>
        </form>
        <p class="field__hint">WA memakai nomor demo; template: “<?= e(A::waText($d)) ?>”</p>
        <?php } ?>
        <h3>Log tindakan</h3>
        <?php if ($log === []) { ?><p class="muted">Belum ada tindakan.</p><?php } else { ?>
        <ol class="timeline">
          <?php foreach ($log as $l) { ?>
            <li><span class="mono muted"><?= e(wib($l['created_at'], 'd/m H:i')) ?></span> <b><?= e(A::ACTIONS[$l['action']] ?? $l['action']) ?></b> · <?= e($l['name'] ?? 'Sistem') ?><?= $l['note'] !== null ? '<br><span class="muted">' . e($l['note']) . '</span>' : '' ?></li>
          <?php } ?>
        </ol>
        <?php } ?>
      </div>
    </section>
    <?php } ?>
  </div>
  <script type="application/json" id="boot"><?= json_script($boot) ?></script>
</main>
