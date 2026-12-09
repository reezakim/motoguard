<?php

declare(strict_types=1);

use MotoGuard\Controllers\RekapController;

/**
 * @var array<string, mixed> $d
 * @var string $preset
 * @var string|null $error
 * @var string $fromLocal
 * @var string $toLocal
 */
$rev = $d['revenue'];
$days = $d['per_day'];
$max = max(1, ...array_column($days, 'value'));
// Skala "bagus": 1/2/5 × 10^n di atas maksimum.
$mag = 10 ** (int) floor(log10($max));
$top = (int) (array_values(array_filter([$mag, 2 * $mag, 5 * $mag, 10 * $mag], static fn($v) => $v >= $max))[0]);
$W = 1000;
$H = 200;
$padL = 64;
$padB = 24;
$plotW = $W - $padL - 8;
$plotH = $H - $padB - 12;
$n = count($days);
$slot = $plotW / max(1, $n);
$bw = max(2, min(28, $slot - 2));
$rb = static fn(int $v): string => $v >= 1000000 ? str_replace('.', ',', (string) round($v / 1000000, 1)) . ' jt' : ($v >= 1000 ? round($v / 1000) . ' rb' : (string) $v);
$maxIdx = array_search($max, array_column($days, 'value'), true);
$bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$tgl = static fn(string $ymd): string => (int) substr($ymd, 8, 2) . ' ' . $bulan[(int) substr($ymd, 5, 2)];
$statusMax = max(1, ...array_values($d['by_status']));
$violMax = max(1, ...array_column($d['violations'], 'count') ?: [1]);
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Rekap</h1>
    <p class="sub">Transaksi dihitung menurut tanggal mulai; pendapatan dari transaksi selesai menurut tanggal kembali. Pelanggaran = poin risiko (R6) yang tercatat di periode.</p>
  </div>
  <form class="filters" method="get" action="/rekap">
    <nav class="chips" aria-label="Periode cepat">
      <?php foreach (RekapController::PRESETS as $k => $label) { ?>
        <a class="chip" href="/rekap?p=<?= e($k) ?>"<?= $preset === (string) $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php } ?>
    </nav>
    <label class="field"><span class="field__label">Dari</span><input class="input" type="date" name="from" value="<?= e($fromLocal) ?>"></label>
    <label class="field"><span class="field__label">Sampai</span><input class="input" type="date" name="to" value="<?= e($toLocal) ?>"<?= $error !== null ? ' aria-invalid="true"' : '' ?>></label>
    <button class="btn" type="submit">Tampilkan</button>
    <?php if ($error !== null) { ?><p class="field__error" role="alert"><?= e($error) ?></p><?php } ?>
  </form>

  <div class="stat-line panel panel__body">
    <div><b class="num"><?= (int) $d['transactions'] ?></b><span>transaksi (tanpa batal)</span></div>
    <div><b class="num"><?= rupiah($rev['total']) ?></b><span>pendapatan dari <?= (int) $rev['n'] ?> transaksi selesai</span></div>
    <div><b class="num"><?= rupiah($rev['n'] > 0 ? intdiv($rev['total'], $rev['n']) : 0) ?></b><span>rata-rata per transaksi</span></div>
    <div><b class="num"><?= rupiah($rev['zone']) ?></b><span>biaya luar zona (R4)</span></div>
    <div><b class="num"><?= rupiah($rev['late']) ?></b><span>denda telat</span></div>
  </div>

  <section class="panel">
    <div class="panel__head"><h2>Pendapatan per hari</h2><span class="muted"><?= e($tgl($days[0]['date'])) ?> – <?= e($tgl($days[$n - 1]['date'])) ?></span></div>
    <div class="panel__body">
      <?php if ($rev['n'] === 0) { ?>
        <div class="empty"><?= icon('chart-bar') ?>Belum ada transaksi selesai di periode ini.</div>
      <?php } else { ?>
      <svg class="colchart" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="Pendapatan per hari, tertinggi <?= e(rupiah($max)) ?>">
        <?php foreach ([0, 0.5, 1] as $f) {
            $y = round(12 + $plotH * (1 - $f), 1); ?>
          <line class="grid" x1="<?= $padL ?>" x2="<?= $W - 8 ?>" y1="<?= $y ?>" y2="<?= $y ?>"/>
          <text class="axis" x="<?= $padL - 8 ?>" y="<?= $y + 4 ?>" text-anchor="end"><?= e($rb((int) ($top * $f))) ?></text>
        <?php } ?>
        <?php foreach ($days as $i => $day) {
            $h = $day['value'] / $top * $plotH;
            $x = round($padL + $i * $slot + ($slot - $bw) / 2, 1);
            if ($day['value'] > 0) { ?>
          <g class="col">
            <rect class="col__hit" x="<?= round($padL + $i * $slot, 1) ?>" y="12" width="<?= round($slot, 1) ?>" height="<?= $plotH ?>"/>
            <rect class="col__bar" x="<?= $x ?>" y="<?= round(12 + $plotH - $h, 1) ?>" width="<?= round($bw, 1) ?>" height="<?= round(max(1, $h), 1) ?>" rx="2"/>
            <title><?= e($tgl($day['date']) . ': ' . rupiah($day['value'])) ?></title>
          </g>
            <?php }
            if ($i === $maxIdx) { ?>
          <text class="val" x="<?= round($x + $bw / 2, 1) ?>" y="<?= round(12 + $plotH - $h - 6, 1) ?>" text-anchor="middle"><?= e($rb($day['value'])) ?></text>
            <?php }
            $step = $n <= 10 ? 1 : (int) ceil($n / 8);
            if ($i % $step === 0 || ($i === $n - 1 && $i % $step >= $step / 2)) { ?>
          <text class="axis" x="<?= round($padL + $i * $slot + $slot / 2, 1) ?>" y="<?= $H - 6 ?>" text-anchor="middle"><?= e($tgl($day['date'])) ?></text>
            <?php }
            } ?>
        <line class="base" x1="<?= $padL ?>" x2="<?= $W - 8 ?>" y1="<?= 12 + $plotH ?>" y2="<?= 12 + $plotH ?>"/>
      </svg>
      <details class="tableview"><summary>Lihat sebagai tabel</summary>
        <table class="table table--compact"><thead><tr><th>Tanggal</th><th class="r">Pendapatan</th></tr></thead><tbody>
          <?php foreach ($days as $day) {
              if ($day['value'] > 0) { ?><tr><td><?= e($tgl($day['date'])) ?></td><td class="r num"><?= rupiah($day['value']) ?></td></tr><?php }
              } ?>
        </tbody></table>
      </details>
      <?php } ?>
    </div>
  </section>

  <div class="grid-2">
    <section class="panel">
      <div class="panel__head"><h2>Transaksi per status</h2></div>
      <div class="panel__body bars">
        <?php foreach (RekapController::STATUS_LABELS as $k => $label) {
            $v = (int) $d['by_status'][$k]; ?>
          <div class="bars__row"><span><?= e($label) ?></span>
            <svg viewBox="0 0 100 14" preserveAspectRatio="none" aria-hidden="true"><rect class="bar<?= $k === 'telat' && $v > 0 ? ' bar--bad' : '' ?>" x="0" y="1" width="<?= round($v / $statusMax * 100, 2) ?>" height="12" rx="2"/></svg>
            <b class="num r"><?= $v ?></b></div>
        <?php } ?>
      </div>
    </section>
    <section class="panel">
      <div class="panel__head"><h2>Pelanggaran per jenis</h2><span class="muted">R6</span></div>
      <div class="panel__body bars">
        <?php if ($d['violations'] === []) { ?><p class="muted">Tidak ada pelanggaran tercatat di periode ini.</p><?php } ?>
        <?php foreach ($d['violations'] as $v) { ?>
          <div class="bars__row" title="<?= (int) $v['points'] ?> poin"><span><?= e($v['label']) ?></span>
            <svg viewBox="0 0 100 14" preserveAspectRatio="none" aria-hidden="true"><rect class="bar" x="0" y="1" width="<?= round($v['count'] / $violMax * 100, 2) ?>" height="12" rx="2"/></svg>
            <b class="num r"><?= (int) $v['count'] ?></b></div>
        <?php } ?>
      </div>
    </section>
  </div>
</main>
