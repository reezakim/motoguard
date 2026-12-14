<?php

declare(strict_types=1);
/**
 * @var array<string, mixed> $profile
 * @var list<array<string, mixed>> $rentals
 */
$statusMap = [
    'dipesan' => ['off', 'Menunggu persetujuan'],
    'aktif' => ['move', 'Sedang disewa'],
    'selesai' => ['ok', 'Selesai'],
    'batal' => ['off', 'Dibatalkan'],
];
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Riwayat &amp; Status Sewa</h1>
    <p class="sub">Menampilkan pengajuan dan riwayat transaksi milik akun Anda sendiri.</p>
  </div>

  <?php if ($rentals === []) { ?>
    <div class="empty"><?= icon('receipt') ?>Belum ada riwayat sewa.</div>
  <?php } else { ?>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Kode</th><th>Motor</th><th>Periode (WIB)</th><th>Serah Terima</th><th>Status</th><th class="r">Biaya</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($rentals as $r) {
            [$cls, $lbl] = $statusMap[$r['status']] ?? ['off', (string) $r['status']];
            ?>
          <tr>
            <td class="mono"><?= e((string) $r['code']) ?></td>
            <td><?= e((string) $r['model']) ?> <span class="muted mono"><?= e((string) $r['plate']) ?></span></td>
            <td class="mono">
              <?= e(wib(new DateTimeImmutable((string) $r['start_at'], new DateTimeZone('UTC')), 'd/m/Y H:i')) ?> –
              <?= e(wib(new DateTimeImmutable((string) $r['end_at'], new DateTimeZone('UTC')), 'd/m/Y H:i')) ?>
            </td>
            <td><?= $r['handover_location'] !== null ? e((string) $r['handover_location']) : '<span class="muted">Di cabang rental</span>' ?></td>
            <td><span class="pill pill--<?= e($cls) ?>"><?= e($lbl) ?></span></td>
            <td class="r mono"><?= e(rupiah((int) $r['total'])) ?></td>
            <td>
              <?php if ($r['status'] === 'dipesan') { ?>
                <button type="button" class="btn btn--sm" data-cancel-request="<?= (int) $r['id'] ?>">Batalkan</button>
              <?php } else { ?>
                <span class="muted">—</span>
              <?php } ?>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
    </div>
  <?php } ?>
</main>
