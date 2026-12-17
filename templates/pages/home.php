<?php

declare(strict_types=1);
/**
 * Dashboard Operasional Admin/Petugas: yang perlu ditindak, lalu armada.
 *
 * @var array<string, int> $fleet
 * @var int $pendingVerif
 * @var int $pendingReq
 * @var int $activeRentals
 * @var list<array<string, mixed>> $overdue
 * @var int $openAlerts
 * @var int $openCritical
 * @var list<array<string, mixed>> $units
 * @var list<array<string, mixed>> $recentRenters
 * @var DateTimeImmutable $now
 */
$verifMap = [
    'lolos' => ['ok', 'Disetujui'],
    'menunggu_verifikasi' => ['warn', 'Menunggu verifikasi'],
    'perlu_perbaikan' => ['warn', 'Perlu perbaikan'],
    'perlu_cek_manual' => ['warn', 'Perlu cek manual'],
    'ditolak' => ['danger', 'Ditolak'],
    'belum' => ['off', 'Belum dicek'],
];

// status kartu => [kelas pill, label]
$stateMap = [
    'tersedia' => ['ok', 'Tersedia'],
    'disewa' => ['move', 'Disewa'],
    'telat' => ['warn', 'Telat'],
    'perawatan' => ['off', 'Perawatan'],
];
$nowStr = $now->format('Y-m-d H:i:s.v');
$cards = [];
$counts = array_fill_keys(array_keys($stateMap), 0);
foreach ($units as $u) {
    $late = $u['rental_id'] !== null && (string) $u['end_at'] < $nowStr;
    $state = $late ? 'telat' : (string) $u['status'];
    $counts[$state] = ($counts[$state] ?? 0) + 1;
    $cards[] = ['state' => $state] + $u;
}
$incidentFirst = $openCritical > 0;
$nothingToDo = $openAlerts === 0 && $overdue === [] && $pendingVerif === 0 && $pendingReq === 0;
$incidentItem = $openAlerts > 0;
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Dashboard Operasional</h1>
    <p class="sub"><?= $activeRentals ?> sewa aktif, <?= (int) ($fleet['tersedia'] ?? 0) ?> motor siap disewakan.</p>
  </div>

  <section aria-labelledby="todo-title">
    <div class="section-head"><h2 id="todo-title">Perlu tindakan sekarang</h2></div>
    <?php if ($nothingToDo) { ?>
      <p class="panel empty">Tidak ada yang perlu ditindak. Tidak ada insiden terbuka.<?= $activeRentals === 0 ? ' Belum ada sewa aktif.' : '' ?></p>
    <?php } else { ?>
      <ul class="todo">
        <?php if ($incidentItem && $incidentFirst) { ?>
          <li class="todo__item todo__item--danger">
            <div class="todo__text"><b><?= $openAlerts ?> insiden terbuka, <?= $openCritical ?> di antaranya kritis</b><span>Periksa dan tandai setelah ditangani.</span></div>
            <a class="btn btn--primary" href="/insiden">Tangani insiden</a>
          </li>
        <?php } ?>
        <?php foreach ($overdue as $o) { ?>
          <li class="todo__item todo__item--warn">
            <span class="plate plate--lg"><?= e((string) $o['plate']) ?></span>
            <div class="todo__text"><b>Telat dikembalikan</b><span><?= e((string) $o['renter_name']) ?>, jatuh tempo <?= e(wib((string) $o['end_at'], 'd/m H:i')) ?> WIB (<?= e((string) $o['code']) ?>)</span></div>
            <a class="btn btn--primary" href="/sewa?id=<?= (int) $o['id'] ?>&amp;kembali=1">Proses pengembalian</a>
          </li>
        <?php } ?>
        <?php if ($incidentItem && !$incidentFirst) { ?>
          <li class="todo__item">
            <div class="todo__text"><b><?= $openAlerts ?> insiden terbuka</b><span>Periksa dan tandai setelah ditangani.</span></div>
            <a class="btn" href="/insiden">Buka insiden</a>
          </li>
        <?php } ?>
        <?php if ($pendingVerif > 0) { ?>
          <li class="todo__item">
            <div class="todo__text"><b><?= $pendingVerif ?> penyewa menunggu verifikasi</b><span>Cek identitas sebelum sewa dibuat.</span></div>
            <a class="btn" href="/penyewa">Periksa penyewa</a>
          </li>
        <?php } ?>
        <?php if ($pendingReq > 0) { ?>
          <li class="todo__item">
            <div class="todo__text"><b><?= $pendingReq ?> pesanan belum diserahkan</b><span>Aktifkan saat motor diambil.</span></div>
            <a class="btn" href="/sewa">Lihat penyewaan</a>
          </li>
        <?php } ?>
      </ul>
    <?php } ?>
  </section>

  <section aria-labelledby="fleet-title" data-fleet-section>
    <div class="section-head">
      <h2 id="fleet-title">Armada</h2>
      <a class="btn btn--sm" href="/armada">Kelola armada</a>
    </div>
    <?php if ($cards === []) { ?>
      <p class="panel empty">Belum ada motor terdaftar. Tambahkan lewat Kelola armada.</p>
    <?php } else { ?>
      <div class="filters">
        <div class="chips" role="group" aria-label="Saring status armada" data-card-filter>
          <button type="button" class="chip" aria-pressed="true" data-f="semua">Semua <b><?= count($cards) ?></b></button>
          <?php foreach ($stateMap as $key => [, $label]) { ?>
            <button type="button" class="chip" aria-pressed="false" data-f="<?= e($key) ?>"><?= e($label) ?> <b><?= $counts[$key] ?></b></button>
          <?php } ?>
        </div>
        <label class="search push">
          <span class="sr-only">Cari plat, model, atau penyewa</span>
          <?= icon('search') ?><input class="input" type="search" placeholder="Cari plat, model, penyewa" data-card-search autocomplete="off">
        </label>
      </div>
      <ul class="fleet-cards">
        <?php foreach ($cards as $card) {
            [$pc, $pl] = $stateMap[$card['state']] ?? ['off', (string) $card['state']]; ?>
          <li class="fleet-card" data-card data-state="<?= e((string) $card['state']) ?>">
            <span class="plate"><?= e((string) $card['plate']) ?></span>
            <span class="fleet-card__model"><?= e((string) $card['model']) ?></span>
            <span class="pill pill--<?= e($pc) ?>"><?= e($pl) ?></span>
            <?php if ($card['rental_id'] !== null) { ?>
              <a class="fleet-card__who" href="/sewa?id=<?= (int) $card['rental_id'] ?>"><?= e((string) $card['renter_name']) ?>, kembali <?= e(wib((string) $card['end_at'], 'd/m H:i')) ?></a>
            <?php } ?>
          </li>
        <?php } ?>
      </ul>
      <p class="panel empty" data-card-empty hidden>Tidak ada motor yang cocok dengan saringan ini.</p>
    <?php } ?>
  </section>

  <section class="panel panel__body">
    <h2>Pendaftaran penyewa terbaru</h2>
    <?php if ($recentRenters === []) { ?>
      <p class="muted">Belum ada penyewa terdaftar. Penyewa baru dapat mendaftar melalui halaman <a href="/register">/register</a>.</p>
    <?php } else { ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Kode</th><th>Nama</th><th>No HP</th><th>Status Verifikasi</th><th>Terdaftar (WIB)</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($recentRenters as $r) {
            [$vc, $vl] = $verifMap[$r['verification']] ?? ['off', (string) $r['verification']]; ?>
          <tr>
            <td class="mono"><?= e((string) $r['code']) ?></td>
            <td><?= e((string) ($r['name'] ?? $r['code'])) ?></td>
            <td class="mono muted"><?= e((string) $r['phone_masked']) ?></td>
            <td><span class="pill pill--<?= e($vc) ?>"><?= e($vl) ?></span></td>
            <td class="mono muted"><?= e(wib((string) $r['created_at'], 'd/m/Y H:i')) ?></td>
            <td><a class="btn btn--sm" href="/penyewa?id=<?= (int) $r['id'] ?>">Periksa</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table></div>
    <?php } ?>
  </section>
</main>
