<?php

declare(strict_types=1);
/**
 * @var list<array<string, mixed>> $units
 * @var int $totalItems
 * @var int $page
 * @var int $totalPages
 * @var string $status
 * @var string $q
 * @var array<string, mixed>|null $edit
 * @var bool $isNew
 */
$statusPill = ['tersedia' => 'ok', 'disewa' => 'move', 'perawatan' => 'off', 'nonaktif' => 'off'];
$showForm = $edit !== null || $isNew;
$u = $edit ?? ['code' => '', 'plate' => '', 'model' => '', 'daily_rate' => '', 'status' => 'tersedia', 'notes' => '', 'device_id' => ''];
$queryParams = array_filter(['status' => $status !== 'semua' ? $status : '', 'q' => $q], static fn(string $v): bool => $v !== '');
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Armada</h1>
    <a class="btn btn--primary" href="/armada?baru=1"><?= icon('plus') ?>Tambah unit</a>
    <p class="sub"><?= $totalItems ?> unit sesuai filter. Kelola status ketersediaan, tarif harian, dan catatan perawatan armada.</p>
  </div>
  <form class="filters" method="get" action="/armada">
    <label class="search"><span class="sr-only">Cari unit motor</span><?= icon('search', 'icon--sm') ?>
      <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari kode, plat, atau model"></label>
    <label class="field" style="margin:0"><span class="sr-only">Status armada</span>
      <select class="select" name="status" aria-label="Status armada">
        <?php foreach (\MotoGuard\Controllers\ArmadaController::FILTER_STATUSES as $k => $label) { ?>
          <option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select></label>
    <button class="btn btn--primary btn--sm" type="submit">Filter</button>
    <?php if ($status !== 'semua' || $q !== '') { ?>
      <a class="btn btn--sm" href="/armada">Reset</a>
    <?php } ?>
  </form>
  <div class="<?= $showForm ? 'split' : '' ?>">
    <div class="table-wrap">
      <?php if ($units === []) { ?>
        <div class="empty"><?= icon('motorbike') ?><?= $q !== '' || $status !== 'semua' ? 'Tidak ada motor yang cocok dengan filter ini.' : 'Belum ada motor terdaftar.' ?></div>
      <?php } else { ?>
      <table class="table">
        <thead><tr><th>Kode</th><th>Plat</th><th>Model</th><th>Status</th><th class="r">Tarif/hari</th><th>Catatan</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($units as $row) { ?>
          <tr>
            <td class="mono"><?= e($row['code']) ?></td>
            <td><span class="plate"><?= e($row['plate']) ?></span></td>
            <td><?= e($row['model']) ?></td>
            <td><span class="pill pill--<?= $statusPill[$row['status']] ?? 'off' ?>"><?= e(ucfirst((string) $row['status'])) ?></span></td>
            <td class="r"><?= rupiah((int) $row['daily_rate']) ?></td>
            <td class="muted"><?= $row['notes'] !== null && $row['notes'] !== '' ? e((string) $row['notes']) : '—' ?></td>
            <td class="actions">
              <a class="btn btn--sm" href="/armada?edit=<?= (int) $row['id'] ?>">Ubah</a>
            </td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php
          $basePath = '/armada';
          include dirname(__DIR__) . '/partials/pagination.php';
      } ?>
    </div>
    <?php if ($showForm) { ?>
    <section class="panel">
      <div class="panel__head"><h2><?= $edit !== null ? 'Ubah unit ' . e($edit['code']) : 'Tambah unit' ?></h2></div>
      <form class="panel__body form" data-api="<?= $edit !== null ? '/api/units/' . (int) $edit['id'] : '/api/units' ?>" data-method="<?= $edit !== null ? 'PUT' : 'POST' ?>" data-redirect="/armada" data-toast="Unit tersimpan" novalidate>
        <p class="notice notice--danger" data-form-error hidden role="alert"></p>
        <div class="form-grid">
          <label class="field"><span class="field__label">Kode unit</span>
            <input class="input input--mono" name="code" value="<?= e($u['code']) ?>" placeholder="MTR-009" required autofocus>
            <span class="field__error" data-error-for="code" hidden></span></label>
          <label class="field"><span class="field__label">Plat nomor</span>
            <input class="input input--mono" name="plate" value="<?= e($u['plate']) ?>" placeholder="D 1234 ABC" required>
            <span class="field__error" data-error-for="plate" hidden></span></label>
          <label class="field span-2"><span class="field__label">Model</span>
            <input class="input" name="model" value="<?= e($u['model']) ?>" placeholder="Honda Vario 160" required>
            <span class="field__error" data-error-for="model" hidden></span></label>
          <label class="field"><span class="field__label">Tarif harian (Rp)</span>
            <input class="input num" name="daily_rate" inputmode="numeric" value="<?= e($u['daily_rate']) ?>" placeholder="100000" required>
            <span class="field__error" data-error-for="daily_rate" hidden></span></label>
          <label class="field"><span class="field__label">Status</span>
            <?php if (($u['status'] ?? '') === 'disewa') { ?>
              <input class="input" value="Disewa (berubah lewat transaksi)" disabled><input type="hidden" name="status" value="disewa">
            <?php } else { ?>
              <select class="select" name="status">
                <?php foreach (\MotoGuard\Controllers\ArmadaController::STATUSES as $k => $label) { ?>
                  <option value="<?= e($k) ?>"<?= $u['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php } ?>
              </select>
            <?php } ?>
            <span class="field__error" data-error-for="status" hidden></span></label>
          <label class="field span-2"><span class="field__label">Catatan</span>
            <textarea class="textarea" name="notes"><?= e($u['notes'] ?? '') ?></textarea></label>
        </div>
        <div class="btn-row">
          <button class="btn btn--primary" type="submit">Simpan unit</button>
          <a class="btn btn--text" href="/armada">Batal</a>
          <?php if ($edit !== null && $edit['status'] !== 'disewa') { ?>
            <button class="btn btn--danger" type="button" data-action="/api/units/<?= (int) $edit['id'] ?>/delete" data-confirm="Hapus unit <?= e($edit['plate']) ?>? Unit yang punya riwayat sewa hanya dinonaktifkan." data-redirect="/armada" data-toast="Unit dihapus/nonaktif">Hapus</button>
          <?php } ?>
        </div>
      </form>
    </section>
    <?php } ?>
  </div>
</main>
