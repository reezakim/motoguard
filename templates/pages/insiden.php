<?php

declare(strict_types=1);

use MotoGuard\Controllers\ApiAlertController as A;
use MotoGuard\Rules\Escalation;

/**
 * @var list<array<string, mixed>> $alerts
 * @var int $totalItems
 * @var int $page
 * @var int $totalPages
 * @var string $state
 * @var string $sev
 * @var string $q
 * @var array<string, int> $counts
 * @var array<string, mixed>|null $detail
 * @var list<array<string, mixed>> $log
 * @var list<array<string, mixed>> $units
 */
$sevPill = ['kritis' => 'critical', 'bahaya' => 'danger', 'peringatan' => 'warn', 'info' => 'off'];
$icons = [
    'overdue' => 'clock', 'keterlambatan' => 'clock', 'gagal_hadir' => 'user-x',
    'kendala_komunikasi' => 'alert-circle', 'kerusakan_unit' => 'alert-triangle', 'laporan_manual' => 'pencil',
];
$queryParams = array_filter(['status' => $state !== 'terbuka' ? $state : '', 'q' => $q], static fn(string $v): bool => $v !== '');
$link = static fn(array $over): string => '/insiden' . (($p = array_filter($over + $queryParams, static fn($v) => $v !== '' && $v !== 'terbuka')) !== [] ? '?' . http_build_query($p) : '');
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Insiden Operasional</h1>
    <p class="sub">Pencatatan keterlambatan (berdasarkan jatuh tempo sewa), gagal hadir, kendala komunikasi, dan laporan manual petugas. Tanpa tanggapan <?= intdiv(\MotoGuard\Support\Env::int('ESCALATE_SEC', 600), 60) ?> menit → naik ke pemilik.</p>
  </div>
  <form class="filters" method="get" action="/insiden">
    <label class="search"><span class="sr-only">Cari insiden</span><?= icon('search', 'icon--sm') ?>
      <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari keterangan, plat, atau kode sewa"></label>
    <label class="field"><span class="sr-only">Status insiden</span>
      <select class="select" name="status" aria-label="Status insiden">
        <?php foreach (A::STATUS_FILTERS as $k => $label) { ?>
          <option value="<?= e($k) ?>"<?= $state === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select></label>
    <button class="btn" type="submit">Filter</button>
    <?php if ($state !== 'terbuka' || $q !== '' || $sev !== '') { ?>
      <a class="btn btn--sm" href="/insiden">Reset</a>
    <?php } ?>
  </form>

  <div class="<?= $detail !== null ? 'split' : '' ?>">
    <div class="table-wrap">
      <?php if ($alerts === []) { ?>
        <div class="empty"><?= icon('shield-check') ?><?= $q !== '' || $state !== 'terbuka' ? 'Tidak ada insiden yang cocok dengan filter ini.' : 'Tidak ada insiden terbuka.' ?></div>
      <?php } else { ?>
      <?php
          $bulkId = 'bulk-insiden';
          $bulkNoun = 'insiden';
          $bulkActions = [['label' => 'Tandai ditangani', 'url' => '/api/alerts/bulk-ack', 'icon' => 'check', 'title' => 'Tandai {n} insiden ditangani?',
              'note' => 'Insiden yang sudah ditangani dilewati. Riwayat tindakannya tetap tersimpan.']];
          if (($user['role'] ?? '') === 'admin') {
              $bulkActions[] = ['label' => 'Hapus', 'url' => '/api/alerts/bulk-delete', 'icon' => 'trash', 'danger' => true, 'title' => 'Hapus {n} insiden?',
                  'note' => 'Insiden dan riwayat tindakannya terhapus permanen. Pakai untuk alert uji atau duplikat, bukan untuk menutup kejadian nyata.'];
          }
          include dirname(__DIR__) . '/partials/bulk-bar.php';
          ?>
      <table class="table" data-bulk="bulk-insiden">
        <thead><tr><th class="sel"><input type="checkbox" data-bulk-all aria-label="Pilih semua di halaman ini"></th><th>Waktu</th><th>Tingkat</th><th>Kejadian</th><th class="hide-split">Penyewa</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($alerts as $a) { ?>
          <tr class="sev-row sev-row--<?= e($a['severity']) ?>"<?= $detail !== null && (int) $detail['id'] === (int) $a['id'] ? ' aria-current="true"' : '' ?>>
            <td class="sel"><input type="checkbox" data-bulk-id="<?= (int) $a['id'] ?>" data-bulk-label="<?= e($a['plate'] . ' · ' . (A::TYPES[$a['type']] ?? $a['type'])) ?>" aria-label="Pilih <?= e($a['plate'] . ' · ' . (A::TYPES[$a['type']] ?? $a['type'])) ?>"></td>
            <td class="mono muted"><?= e(wib($a['created_at'], 'd/m H:i')) ?></td>
            <td><span class="pill pill--<?= $sevPill[$a['severity']] ?? 'off' ?>"><?= e(A::SEVERITIES[$a['severity']] ?? $a['severity']) ?></span></td>
            <td><div class="incident"><?= icon($icons[$a['type']] ?? 'alert-circle', 'icon--sm') ?><span><b><?= e(A::TYPES[$a['type']] ?? $a['type']) ?></b> <span class="plate"><?= e($a['plate']) ?></span><br><span class="muted clamp"><?= e($a['message']) ?></span></span></div></td>
            <td class="hide-split"><?= e($a['renter_name'] ?? '-') ?></td>
            <td><?php if ($a['ack_at'] !== null) { ?><span class="pill pill--ok">Ditangani</span><?php } else { ?><span class="muted">Terbuka · <?= e(Escalation::LEVELS[(int) $a['escalation_level']] ?? 'Petugas') ?></span><?php } ?></td>
            <td class="actions"><a class="btn btn--sm" href="<?= e($link(['id' => (int) $a['id']])) ?>">Detail</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php
              $basePath = '/insiden';
          include dirname(__DIR__) . '/partials/pagination.php';
      } ?>
    </div>

    <?php if ($detail !== null) {
        $d = $detail; ?>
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
        <?php if ($d['ack_at'] === null) { ?>
        <form class="form" data-api="/api/alerts/<?= (int) $d['id'] ?>/ack" data-redirect="reload" data-toast="Insiden ditandai ditangani" novalidate>
          <label class="field"><span class="field__label">Catatan penanganan (opsional)</span>
            <input class="input" name="note" placeholder="mis. Penyewa dihubungi dan sepakat mengembalikan pukul 16.00."></label>
          <div class="btn-row">
            <button class="btn btn--primary" type="submit"><?= icon('check') ?>Tandai ditangani</button>
            <a class="btn" href="<?= e(A::waLink($d)) ?>" target="_blank" rel="noopener" data-wa="<?= (int) $d['id'] ?>"><?= icon('brand-whatsapp') ?>Kirim WA</a>
            <?php if ((int) $d['escalation_level'] < Escalation::MAX_LEVEL) { ?>
              <button class="btn" type="button" data-action="/api/alerts/<?= (int) $d['id'] ?>/escalate" data-confirm="Eskalasi ke pemilik sekarang?" data-redirect="reload" data-toast="Dieskalasi ke pemilik"><?= icon('arrow-up') ?>Eskalasi ke pemilik</button>
            <?php } ?>
          </div>
        </form>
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

  <section class="panel panel__body">
    <h2>Catat Insiden Operasional Manual</h2>
    <form class="form" data-api="/api/alerts" data-method="POST" data-redirect="reload" data-toast="Insiden operasional dicatat" novalidate>
      <p class="notice notice--danger" data-form-error hidden role="alert"></p>
      <div class="form-grid">
        <label class="field"><span class="field__label">Unit</span>
          <select class="select" name="unit_id" required>
            <option value="">Pilih unit…</option>
            <?php foreach ($units as $u) { ?><option value="<?= (int) $u['id'] ?>"><?= e($u['plate'] . ' · ' . $u['model']) ?></option><?php } ?>
          </select></label>
        <label class="field"><span class="field__label">Jenis insiden</span>
          <select class="select" name="type">
            <?php foreach (A::OPERATIONAL_TYPES as $tk => $tl) { ?><option value="<?= e($tk) ?>"><?= e($tl) ?></option><?php } ?>
          </select></label>
        <label class="field"><span class="field__label">Tingkat</span>
          <select class="select" name="severity">
            <?php foreach (A::SEVERITIES as $sk => $sl) { ?><option value="<?= e($sk) ?>"<?= $sk === 'peringatan' ? ' selected' : '' ?>><?= e($sl) ?></option><?php } ?>
          </select></label>
        <label class="field span-2"><span class="field__label">Keterangan / kronologi</span>
          <input class="input" type="text" name="message" required placeholder="mis. Penyewa belum merespons konfirmasi jadwal pengembalian." maxlength="500"></label>
      </div>
      <button class="btn btn--primary" type="submit">Simpan insiden</button>
    </form>
  </section>
</main>
