<?php

declare(strict_types=1);
/**
 * @var array<string, mixed> $profile
 * @var list<array<string, mixed>> $rentals
 */
$badge = match ($profile['verification_status']) {
    'disetujui' => ['ok', 'Disetujui'],
    'perlu_perbaikan' => ['warn', 'Perlu perbaikan'],
    'ditolak' => ['danger', 'Ditolak'],
    default => ['off', 'Menunggu pemeriksaan'],
};
$activeRentals = array_values(array_filter($rentals, static fn(array $r): bool => in_array($r['status'], ['dipesan', 'aktif'], true)));
?>
<main class="page page--narrow" id="main">
  <div class="page-head">
    <h1>Selamat datang, <?= e((string) $profile['name']) ?></h1>
    <p class="sub">Kode penyewa <span class="mono"><?= e((string) $profile['code']) ?></span> · Portal Penyewa MotoGuard</p>
  </div>

  <section class="panel panel__body">
    <h2>Status Verifikasi Identitas</h2>
    <p><span class="pill pill--<?= e($badge[0]) ?>"><?= e($badge[1]) ?></span></p>
    <p><?= e((string) $profile['verification_message']) ?></p>
    <p class="btn-row">
      <a class="btn" href="/customer/profil">Lengkapi Profil, Dokumen &amp; Lokasi</a>
      <?php if ($profile['can_request_rental']) { ?>
        <a class="btn btn--primary" href="/customer/katalog">Lihat Katalog &amp; Ajukan Sewa</a>
      <?php } ?>
    </p>
  </section>

  <section class="panel panel__body">
    <h2>Pengajuan &amp; Sewa Berjalan</h2>
    <?php if ($activeRentals === []) { ?>
      <p class="muted">Belum ada pengajuan atau sewa aktif saat ini.</p>
    <?php } else { ?>
      <table class="table">
        <thead><tr><th>Kode</th><th>Motor</th><th>Jadwal</th><th>Status</th><th class="r">Estimasi</th></tr></thead>
        <tbody>
        <?php foreach ($activeRentals as $r) { ?>
          <tr>
            <td class="mono"><?= e((string) $r['code']) ?></td>
            <td><?= e((string) $r['model']) ?> <span class="muted mono"><?= e((string) $r['plate']) ?></span></td>
            <td class="mono"><?= e(wib(new DateTimeImmutable((string) $r['start_at'], new DateTimeZone('UTC')), 'd/m H:i')) ?> – <?= e(wib(new DateTimeImmutable((string) $r['end_at'], new DateTimeZone('UTC')), 'd/m H:i')) ?> WIB</td>
            <td><span class="pill pill--<?= $r['status'] === 'aktif' ? 'move' : 'off' ?>"><?= $r['status'] === 'dipesan' ? 'Menunggu persetujuan' : 'Sedang disewa' ?></span></td>
            <td class="r mono"><?= e(rupiah((int) $r['total'])) ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <p><a class="btn btn--sm" href="/customer/riwayat">Lihat seluruh riwayat</a></p>
    <?php } ?>
  </section>
</main>
