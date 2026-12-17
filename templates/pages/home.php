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
 * @var array<string, list<string>> $problems
 * @var int $otherAlerts
 * @var list<int> $nikRefill
 * @var string $filter
 * @var string $q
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
$counts = ['semua' => 0, 'disewa' => 0, 'tersedia' => 0, 'bermasalah' => 0];
foreach ($units as $u) {
    $late = $u['rental_id'] !== null && (string) $u['end_at'] < $nowStr;
    $state = $late ? 'telat' : (string) $u['status'];
    $trouble = $late || (int) $u['open_alerts'] > 0;
    $counts['semua']++;
    $counts['disewa'] += $u['rental_id'] !== null ? 1 : 0;
    $counts['tersedia'] += $state === 'tersedia' ? 1 : 0;
    $counts['bermasalah'] += $trouble ? 1 : 0;
    $inFilter = match ($filter) {
        'disewa' => $u['rental_id'] !== null,
        'tersedia' => $state === 'tersedia',
        'bermasalah' => $trouble,
        default => true,
    };
    $inSearch = $q === '' || mb_stripos((string) $u['plate'] . ' ' . $u['model'] . ' ' . ($u['renter_name'] ?? ''), $q) !== false;
    if ($inFilter && $inSearch) {
        $cards[] = ['state' => $state, 'late' => $late] + $u;
    }
}
$filterLabels = ['semua' => 'Semua', 'disewa' => 'Disewa', 'tersedia' => 'Tersedia', 'bermasalah' => 'Bermasalah'];
$filterUrl = static fn(string $f): string => '/?' . http_build_query(array_filter(['f' => $f === 'semua' ? '' : $f, 'q' => $q], static fn(string $v): bool => $v !== ''));
$plates = static fn(array $list): string => implode(', ', array_slice($list, 0, 3)) . (count($list) > 3 ? ' dan ' . (count($list) - 3) . ' lainnya' : '');

$incidentFirst = $openCritical > 0;
$incidentItem = $openAlerts > 0;
$nothingToDo = $openAlerts === 0 && $overdue === [] && $pendingVerif === 0 && $pendingReq === 0 && $nikRefill === [];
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
        <?php if ($problems['geofence_exit'] !== []) { ?>
          <li class="todo__item todo__item--warn">
            <div class="todo__text"><b>Keluar zona: <?= e($plates($problems['geofence_exit'])) ?></b><span>Hubungi penyewa lalu tandai insiden setelah ditangani.</span></div>
            <a class="btn" href="/insiden">Lihat insiden</a>
          </li>
        <?php } ?>
        <?php if ($problems['signal_lost'] !== []) { ?>
          <li class="todo__item todo__item--warn">
            <div class="todo__text"><b>Sinyal hilang: <?= e($plates($problems['signal_lost'])) ?></b><span>Posisi terakhir masih tersimpan. Hubungi penyewa.</span></div>
            <a class="btn" href="/insiden">Lihat insiden</a>
          </li>
        <?php } ?>
        <?php if ($problems['phone_battery_low'] !== []) { ?>
          <li class="todo__item">
            <div class="todo__text"><b>Baterai HP rendah: <?= e($plates($problems['phone_battery_low'])) ?></b><span>Posisi bisa berhenti masuk. Minta penyewa mengisi daya.</span></div>
            <a class="btn" href="/insiden">Lihat insiden</a>
          </li>
        <?php } ?>
        <?php if ($otherAlerts > 0 && !$incidentFirst) { ?>
          <li class="todo__item">
            <div class="todo__text"><b><?= $otherAlerts ?> insiden lain terbuka</b><span>Periksa dan tandai setelah ditangani.</span></div>
            <a class="btn" href="/insiden">Buka insiden</a>
          </li>
        <?php } ?>
        <?php if ($nikRefill !== []) { ?>
          <li class="todo__item">
            <div class="todo__text"><b><?= count($nikRefill) ?> penyewa NIK-nya perlu diisi ulang</b><span>Data lama belum punya NIK terenkripsi. Isi dari KTP asli.</span></div>
            <a class="btn" href="/penyewa<?= count($nikRefill) === 1 ? '?id=' . $nikRefill[0] : '' ?>">Isi NIK</a>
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
    <?php if ($counts['semua'] === 0) { ?>
      <p class="panel empty">Belum ada motor terdaftar. Tambahkan lewat Kelola armada.</p>
    <?php } else { ?>
      <form class="filters" method="get" action="/" data-card-form>
        <nav class="chips" aria-label="Saring status armada" data-card-filter>
          <?php foreach ($filterLabels as $key => $label) { ?>
            <a class="chip<?= $key === 'bermasalah' && $counts[$key] > 0 ? ' chip--bad' : '' ?>" href="<?= e($filterUrl($key)) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?> data-f="<?= e($key) ?>"><?= e($label) ?> <b><?= $counts[$key] ?></b></a>
          <?php } ?>
        </nav>
        <?php if ($filter !== 'semua') { ?><input type="hidden" name="f" value="<?= e($filter) ?>"><?php } ?>
        <label class="search push">
          <span class="sr-only">Cari plat, model, atau penyewa</span>
          <?= icon('search') ?><input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari plat, model, penyewa" data-card-search autocomplete="off">
        </label>
      </form>
      <?php if ($cards === []) { ?>
        <p class="panel empty">Tidak ada motor yang cocok dengan saringan ini. <a href="/">Tampilkan semua</a></p>
      <?php } else { ?>
      <ul class="fleet-cards">
        <?php foreach ($cards as $card) {
            [$pc, $pl] = $stateMap[$card['state']] ?? ['off', (string) $card['state']];
            $hasPhoto = is_string($card['photo_path'] ?? null) && $card['photo_path'] !== '';
            $left = $card['rental_id'] !== null
                ? (new DateTimeImmutable((string) $card['end_at'], new DateTimeZone('UTC')))->getTimestamp() - $now->getTimestamp()
                : null; ?>
          <li class="fleet-card" data-card>
            <?php if ($hasPhoto) { ?>
              <img class="fleet-card__photo" src="/api/units/<?= (int) $card['id'] ?>/photo?s=thumb&amp;v=<?= e((string) $card['photo_path']) ?>" alt="" width="240" height="180" loading="lazy">
            <?php } else { ?>
              <span class="fleet-card__photo fleet-card__photo--none" aria-hidden="true"><?= icon('motorbike') ?></span>
            <?php } ?>
            <div class="fleet-card__row"><span class="plate"><?= e((string) $card['plate']) ?></span>
              <span class="pill pill--<?= e($pc) ?>"><?= e($pl) ?></span></div>
            <span class="fleet-card__model"><?= e((string) $card['model']) ?></span>
            <?php if ((int) $card['open_alerts'] > 0) { ?><span class="pill pill--danger"><?= (int) $card['open_alerts'] ?> insiden terbuka</span><?php } ?>
            <?php if ($card['rental_id'] !== null) { ?>
              <a class="fleet-card__who" href="/sewa?id=<?= (int) $card['rental_id'] ?>"><?= e((string) $card['renter_name']) ?></a>
              <span class="fleet-card__left<?= $left < 0 ? ' bad' : '' ?>"><?= $left < 0 ? 'Telat ' . e(sisa_waktu($left)) : 'Sisa ' . e(sisa_waktu((int) $left)) ?></span>
            <?php } ?>
          </li>
        <?php } ?>
      </ul>
      <?php } ?>
    <?php } ?>
  </section>

  <section class="panel panel__body">
    <h2>Penyewa terbaru</h2>
    <?php if ($recentRenters === []) { ?>
      <p class="muted">Belum ada penyewa terdaftar. Daftarkan lewat menu <a href="/penyewa?baru=1">Penyewa</a>.</p>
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
