<?php

declare(strict_types=1);
/**
 * Dashboard Operasional Admin/Petugas (non-GPS, bersih tanpa statistik/demo palsu).
 *
 * @var array<string, int> $fleet
 * @var int $totalRenters
 * @var int $pendingVerif
 * @var int $pendingReq
 * @var int $activeRentals
 * @var list<array<string, mixed>> $overdue
 * @var int $openAlerts
 * @var list<array<string, mixed>> $recentRenters
 */
$fleetTotal = (int) ($fleet['total'] ?? 0);
$verifMap = [
    'lolos' => ['ok', 'Disetujui'],
    'menunggu_verifikasi' => ['warn', 'Menunggu verifikasi'],
    'perlu_perbaikan' => ['warn', 'Perlu perbaikan'],
    'perlu_cek_manual' => ['warn', 'Perlu cek manual'],
    'ditolak' => ['danger', 'Ditolak'],
    'belum' => ['off', 'Belum dicek'],
];
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Dashboard Operasional</h1>
    <p class="sub">Ringkasan verifikasi penyewa, armada, penyewaan, dan insiden operasional.</p>
  </div>

  <div class="cards" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-bottom:20px">
    <section class="panel panel__body">
      <p class="muted">Penyewa</p>
      <?php if ($totalRenters === 0) { ?>
        <p style="margin:6px 0 10px"><b>Belum ada penyewa terdaftar.</b></p>
      <?php } else { ?>
        <p style="font-size:1.6rem;font-weight:600;margin:4px 0"><?= $totalRenters ?> <span class="muted" style="font-size:.9rem">· <?= $pendingVerif ?> menunggu</span></p>
      <?php } ?>
      <a class="btn btn--sm" href="/penyewa">Kelola penyewa</a>
    </section>

    <section class="panel panel__body">
      <p class="muted">Armada Motor</p>
      <?php if ($fleetTotal === 0) { ?>
        <p style="margin:6px 0 10px"><b>Belum ada motor terdaftar.</b></p>
      <?php } else { ?>
        <p style="font-size:1.6rem;font-weight:600;margin:4px 0"><?= $fleet['tersedia'] ?? 0 ?> <span class="muted" style="font-size:.9rem">tersedia / <?= $fleetTotal ?> total</span></p>
      <?php } ?>
      <a class="btn btn--sm" href="/armada">Kelola armada</a>
    </section>

    <section class="panel panel__body">
      <p class="muted">Penyewaan</p>
      <?php if ($activeRentals === 0 && $pendingReq === 0) { ?>
        <p style="margin:6px 0 10px"><b>Belum ada sewa aktif.</b></p>
      <?php } else { ?>
        <p style="font-size:1.6rem;font-weight:600;margin:4px 0"><?= $activeRentals ?> <span class="muted" style="font-size:.9rem">aktif · <?= $pendingReq ?> pengajuan</span></p>
      <?php } ?>
      <a class="btn btn--sm" href="/sewa">Lihat penyewaan</a>
    </section>

    <section class="panel panel__body">
      <p class="muted">Insiden Operasional</p>
      <?php if ($openAlerts === 0) { ?>
        <p style="margin:6px 0 10px"><b>Tidak ada insiden terbuka.</b></p>
      <?php } else { ?>
        <p style="font-size:1.6rem;font-weight:600;margin:4px 0"><?= $openAlerts ?> <span class="muted" style="font-size:.9rem">terbuka · <?= count($overdue) ?> telat</span></p>
      <?php } ?>
      <a class="btn btn--sm" href="/insiden">Buka insiden</a>
    </section>
  </div>

  <section class="panel panel__body" style="margin-bottom:20px">
    <h2>Pendaftaran Penyewa Terbaru</h2>
    <?php if ($recentRenters === []) { ?>
      <p class="muted">Belum ada penyewa terdaftar. Penyewa baru dapat mendaftar melalui halaman <a href="/register">/register</a>.</p>
    <?php } else { ?>
      <table class="table">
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
            <td><a class="btn btn--sm btn--primary" href="/penyewa?id=<?= (int) $r['id'] ?>">Periksa</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    <?php } ?>
  </section>

  <section class="panel panel__body">
    <h2>Sewa Lewat Jatuh Tempo</h2>
    <?php if ($overdue === []) { ?>
      <p class="muted">Tidak ada sewa aktif yang melewati jadwal pengembalian.</p>
    <?php } else { ?>
      <table class="table">
        <thead><tr><th>Kode</th><th>Unit</th><th>Penyewa</th><th>Jatuh Tempo (WIB)</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($overdue as $o) { ?>
          <tr>
            <td class="mono"><?= e((string) $o['code']) ?></td>
            <td><span class="plate"><?= e((string) $o['plate']) ?></span> <span class="muted"><?= e((string) $o['model']) ?></span></td>
            <td><?= e((string) $o['renter_name']) ?></td>
            <td class="mono bad"><?= e(wib((string) $o['end_at'], 'd/m/Y H:i')) ?></td>
            <td><a class="btn btn--sm" href="/sewa?id=<?= (int) $o['id'] ?>&amp;kembali=1">Proses kembali</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    <?php } ?>
  </section>
</main>
