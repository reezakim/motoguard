<?php

declare(strict_types=1);

use MotoGuard\Domain\Availability;

/**
 * @var list<array<string, mixed>> $units
 * @var DateTimeImmutable $start
 * @var DateTimeImmutable $end
 * @var array<string, string> $errors
 * @var DateTimeImmutable $from
 * @var DateTimeImmutable $to
 * @var array<int, list<array<string, mixed>>> $bars
 * @var DateTimeImmutable $now
 */
const TL_W = 700;
$span = $to->getTimestamp() - $from->getTimestamp();
$x = static fn(DateTimeImmutable $t): float => round(max(0, min(TL_W, ($t->getTimestamp() - $from->getTimestamp()) / $span * TL_W)), 1);
$free = count(array_filter($units, static fn(array $u): bool => $u['available']));
$days = [];
for ($i = 0; $i < 7; ++$i) {
    $days[] = $from->modify("+{$i} days");
}
$hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Ketersediaan</h1>
    <p class="sub">Unit bentrok jika rentang sewa beririsan. Pengembalian dan sewa baru di jam yang sama tidak bentrok.</p>
  </div>
  <form class="filters" method="get" action="/ketersediaan">
    <label class="field"><span class="field__label">Mulai</span>
      <input class="input" type="datetime-local" name="start" value="<?= e(Availability::toLocal($start)) ?>"<?= isset($errors['start']) ? ' aria-invalid="true"' : '' ?>>
      <?php if (isset($errors['start'])) { ?><span class="field__error"><?= e($errors['start']) ?></span><?php } ?></label>
    <label class="field"><span class="field__label">Selesai</span>
      <input class="input" type="datetime-local" name="end" value="<?= e(Availability::toLocal($end)) ?>"<?= isset($errors['end']) ? ' aria-invalid="true"' : '' ?>>
      <?php if (isset($errors['end'])) { ?><span class="field__error"><?= e($errors['end']) ?></span><?php } ?></label>
    <button class="btn btn--primary" type="submit"><?= icon('search') ?>Cek ketersediaan</button>
  </form>
  <p class="lead"><b class="num"><?= $free ?></b> dari <?= count($units) ?> unit tersedia
    <span class="mono"><?= e(wib($start, 'd/m H:i')) ?> → <?= e(wib($end, 'd/m H:i')) ?> WIB</span></p>

  <div class="table-wrap">
    <?php if ($units === []) { ?>
      <div class="empty"><?= icon('motorbike') ?>Belum ada unit aktif. Tambahkan di halaman Armada.</div>
    <?php } else { ?>
    <table class="table table--timeline">
      <thead><tr><th>Unit</th><th class="r">Tarif/hari</th><th>Rentang dipilih</th>
        <th class="tl-col"><div class="days"><?php foreach ($days as $d) { ?><span><?= $hari[(int) $d->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('w')] ?> <?= e(wib($d, 'd/m')) ?></span><?php } ?></div></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($units as $u) { ?>
        <tr>
          <td title="<?= e($u['code'] . ' · ' . $u['model']) ?>"><span class="plate"><?= e($u['plate']) ?></span></td>
          <td class="r num"><?= rupiah($u['daily_rate']) ?></td>
          <td>
            <?php if ($u['available']) { ?><span class="pill pill--ok">Tersedia</span>
            <?php } elseif ($u['reason'] === 'perawatan') { ?><span class="pill pill--off">Perawatan</span>
            <?php } else {
                $c = $u['conflicts'][0]; ?>
              <span class="pill pill--danger">Bentrok</span>
              <small class="muted" title="<?= e($c['code'] . ' · ' . $c['renter']) ?>"><?= $c['late'] ? 'telat, belum kembali' : ($c['status'] === 'dipesan' ? 'dipesan ' : 's.d. ') . e(wib(new DateTimeImmutable($c['end_at']), 'd/m H:i')) ?><?= count($u['conflicts']) > 1 ? ' (+' . (count($u['conflicts']) - 1) . ')' : '' ?></small>
            <?php } ?>
          </td>
          <td class="tl-col">
            <svg class="tl" viewBox="0 0 <?= TL_W ?> 20" preserveAspectRatio="none" role="img" aria-label="Jadwal 7 hari <?= e($u['plate']) ?>">
              <?php for ($i = 1; $i < 7; ++$i) { ?><line class="tl-day" x1="<?= $i * 100 ?>" x2="<?= $i * 100 ?>" y1="0" y2="20"/><?php } ?>
              <?php foreach ($bars[$u['id']] ?? [] as $b) {
                  $x1 = $x($b['start_at']);
                  $x2 = $x($b['draw_end']);
                  if ($x2 <= $x1) {
                      continue;
                  }
                  $late = $b['late']; ?>
                <rect class="tl-bar tl-<?= $late ? 'telat' : e($b['status']) ?>" x="<?= $x1 ?>" y="4" width="<?= round($x2 - $x1, 1) ?>" height="12" rx="2"><title><?= e($b['code'] . ' · ' . $b['renter'] . ' · ' . wib($b['start_at'], 'd/m H:i') . '–' . wib($b['end_at'], 'd/m H:i') . ($late ? ' (telat)' : '')) ?></title></rect>
              <?php } ?>
              <rect class="tl-range" x="<?= $x($start) ?>" y="1" width="<?= max(1, round($x($end) - $x($start), 1)) ?>" height="18"/>
              <?php if ($now >= $from && $now <= $to) { ?><line class="tl-now" x1="<?= $x($now) ?>" x2="<?= $x($now) ?>" y1="0" y2="20"/><?php } ?>
            </svg>
          </td>
          <td class="actions"><?php if ($u['available']) { ?>
            <a class="btn btn--sm" href="/sewa?<?= e(http_build_query(['baru' => 1, 'unit' => $u['id'], 'start' => Availability::toLocal($start), 'end' => Availability::toLocal($end)])) ?>">Sewakan</a>
          <?php } ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
    <?php } ?>
  </div>
  <p class="legend muted"><span class="lg lg--aktif"></span>Disewa <span class="lg lg--dipesan"></span>Dipesan <span class="lg lg--telat"></span>Telat <span class="lg lg--range"></span>Rentang dipilih <span class="lg lg--now"></span>Sekarang</p>
</main>
