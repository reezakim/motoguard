<?php

declare(strict_types=1);
/**
 * @var array<string, mixed> $profile
 * @var list<array{id: int, code: string, model: string, daily_rate: int, status: string, available: bool, reason: ?string}> $units
 * @var string $startLocal
 * @var string $endLocal
 */
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Katalog Motor &amp; Pengajuan Sewa</h1>
    <p class="sub">Pilih periode sewa untuk melihat ketersediaan motor. Pengajuan akan diperiksa dan disetujui oleh petugas sebelum serah terima unit.</p>
  </div>

  <?php if (!$profile['can_request_rental']) { ?>
    <p class="notice notice--warn">Status verifikasi Anda saat ini <b><?= e((string) $profile['verification_status']) ?></b>. Anda dapat melihat katalog, namun pengajuan sewa baru dapat dikirim setelah identitas disetujui petugas.</p>
  <?php } ?>

  <section class="panel panel__body">
    <form method="get" action="/customer/katalog" class="filters">
      <label class="field">
        <span class="field__label">Mulai sewa (WIB)</span>
        <input class="input" type="datetime-local" name="start" value="<?= e($startLocal) ?>" required>
      </label>
      <label class="field">
        <span class="field__label">Selesai sewa (WIB)</span>
        <input class="input" type="datetime-local" name="end" value="<?= e($endLocal) ?>" required>
      </label>
      <button class="btn" type="submit">Cek ketersediaan</button>
    </form>
  </section>

  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Kode</th><th>Model</th><th class="r">Tarif / hari</th><th>Ketersediaan</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($units as $u) { ?>
        <tr>
          <td class="mono"><?= e($u['code']) ?></td>
          <td><?= e($u['model']) ?></td>
          <td class="r mono"><?= e(rupiah($u['daily_rate'])) ?></td>
          <td>
            <?php if ($u['available']) { ?>
              <span class="pill pill--ok">Tersedia</span>
            <?php } else { ?>
              <span class="pill pill--off"><?= $u['reason'] === 'perawatan' ? 'Perawatan' : 'Tidak tersedia pada jadwal ini' ?></span>
            <?php } ?>
          </td>
          <td>
            <?php if ($u['available'] && $profile['can_request_rental']) { ?>
              <button type="button" class="btn btn--primary btn--sm" data-request-unit="<?= (int) $u['id'] ?>" data-unit-label="<?= e($u['model']) ?>" data-start="<?= e($startLocal) ?>" data-end="<?= e($endLocal) ?>">Ajukan sewa</button>
            <?php } else { ?>
              <span class="muted">—</span>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
</main>
