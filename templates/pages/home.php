<?php

declare(strict_types=1);
/**
 * Dashboard Operasional Admin/Petugas (non-GPS).
 *
 * @var array<string, int> $fleet
 * @var int $pendingVerif
 * @var int $pendingReq
 * @var list<array<string, mixed>> $overdue
 * @var int $openAlerts
 */
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Dashboard Operasional</h1>
    <p class="sub">Ringkasan verifikasi penyewa, pengajuan sewa, status armada, dan keterlambatan. MotoGuard tidak melacak posisi motor secara real-time.</p>
  </div>

  <div class="cards" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:20px">
    <section class="panel panel__body">
      <p class="muted">Menunggu Verifikasi</p>
      <p style="font-size:1.8rem;font-weight:600;margin:4px 0"><?= $pendingVerif ?></p>
      <a class="btn btn--sm" href="/penyewa?f=menunggu">Periksa penyewa</a>
    </section>
    <section class="panel panel__body">
      <p class="muted">Pengajuan Sewa Baru</p>
      <p style="font-size:1.8rem;font-weight:600;margin:4px 0"><?= $pendingReq ?></p>
      <a class="btn btn--sm" href="/sewa?f=dipesan">Lihat pengajuan</a>
    </section>
    <section class="panel panel__body">
      <p class="muted">Armada Tersedia / Disewa</p>
      <p style="font-size:1.8rem;font-weight:600;margin:4px 0"><?= $fleet['tersedia'] ?? 0 ?> <span class="muted">/ <?= $fleet['disewa'] ?? 0 ?></span></p>
      <p class="muted" style="margin:0 0 8px">Perawatan: <?= $fleet['perawatan'] ?? 0 ?></p>
      <a class="btn btn--sm" href="/armada">Kelola armada</a>
    </section>
    <section class="panel panel__body">
      <p class="muted">Keterlambatan &amp; Insiden</p>
      <p style="font-size:1.8rem;font-weight:600;margin:4px 0"><?= count($overdue) ?> <span class="muted">telat · <?= $openAlerts ?> terbuka</span></p>
      <a class="btn btn--sm" href="/insiden">Tangani insiden</a>
    </section>
  </div>

  <section class="panel panel__body">
    <h2>Sewa Lewat Jatuh Tempo</h2>
    <?php if ($overdue === []) { ?>
      <p class="muted">Tidak ada transaksi aktif yang melewati jadwal pengembalian.</p>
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
