<?php

declare(strict_types=1);
/**
 * @var list<array<string, mixed>> $renters
 * @var array<string, int> $counts
 * @var string $filter
 * @var string $q
 * @var int $page
 * @var int $totalPages
 * @var int $totalItems
 * @var bool $isNew
 * @var array<string, mixed>|null $detail
 * @var list<array<string, mixed>> $history
 * @var list<array<string, mixed>> $risk
 * @var list<array<string, mixed>> $documents
 * @var bool $canDocs
 * @var bool $isAdmin
 */
$verif = [
    'lolos' => ['ok', 'Disetujui'],
    'menunggu_verifikasi' => ['warn', 'Menunggu verifikasi'],
    'perlu_perbaikan' => ['warn', 'Perlu perbaikan'],
    'perlu_cek_manual' => ['warn', 'Perlu cek manual'],
    'ditolak' => ['danger', 'Ditolak'],
    'belum' => ['off', 'Belum dicek'],
];
$rentalPill = ['dipesan' => 'off', 'aktif' => 'move', 'selesai' => 'ok', 'batal' => 'off'];
$showPanel = $isNew || $detail !== null;
$queryParams = array_filter(['status' => $filter !== 'semua' ? $filter : '', 'q' => $q], static fn(string $v): bool => $v !== '');
$link = static fn(array $over): string => '/penyewa' . (($p = array_filter($over + $queryParams, static fn($v) => $v !== '' && $v !== 'semua')) !== [] ? '?' . http_build_query($p) : '');
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Penyewa</h1>
    <a class="btn btn--primary" href="/penyewa?baru=1"><?= icon('plus') ?>Daftarkan penyewa</a>
    <p class="sub">Pemeriksaan manual identitas penyewa (R1–R3) sebelum diizinkan mengajukan penyewaan.</p>
  </div>
  <form class="filters" method="get" action="/penyewa">
    <label class="search"><span class="sr-only">Cari penyewa</span><?= icon('search', 'icon--sm') ?>
      <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau kode penyewa"></label>
    <label class="field"><span class="sr-only">Status verifikasi</span>
      <select class="select" name="status" aria-label="Status verifikasi">
        <?php foreach (\MotoGuard\Controllers\RenterController::FILTERS as $k => $label) { ?>
          <option value="<?= e($k) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select></label>
    <button class="btn" type="submit">Filter</button>
    <?php if ($filter !== 'semua' || $q !== '') { ?>
      <a class="btn btn--sm" href="/penyewa">Reset</a>
    <?php } ?>
  </form>
  <div class="<?= $showPanel ? 'split' : '' ?>">
    <div class="table-wrap">
      <?php if ($renters === []) { ?>
        <div class="empty"><?= icon('users') ?><?= $q !== '' || $filter !== 'semua' ? 'Tidak ada penyewa yang cocok dengan filter ini.' : 'Belum ada penyewa terdaftar.' ?></div>
      <?php } else { ?>
      <table class="table">
        <thead><tr><th>Kode</th><th>Nama</th><th class="hide-split">NIK</th><th class="hide-split">No HP</th><th>Verifikasi</th><th class="r">Sewa</th><th class="r">Skor risiko</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($renters as $r) {
            [$pc, $pl] = $verif[$r['verification']] ?? ['off', $r['verification']]; ?>
          <tr<?= $detail !== null && (int) $detail['id'] === (int) $r['id'] ? ' aria-current="true"' : '' ?>>
            <td class="mono"><?= e($r['code']) ?></td>
            <td><?= e($r['name']) ?><?php if ($r['nik_needs_refill'] ?? false) { ?> <span class="pill pill--warn">NIK perlu diisi ulang</span><?php } ?></td>
            <td class="mono muted hide-split"><?= e($r['nik_masked']) ?></td>
            <td class="mono muted hide-split"><?= e($r['phone_masked']) ?></td>
            <td>
              <?php if ((bool) $r['blacklisted']) { ?><span class="pill pill--critical"><?= icon('ban', 'icon--sm') ?>Blacklist</span>
              <?php } else { ?><span class="pill pill--<?= $pc ?>"><?= e($pl) ?></span><?php } ?>
            </td>
            <td class="r num"><?= (int) $r['rentals'] ?><?= (int) $r['active'] > 0 ? ' <small class="muted">· ' . (int) $r['active'] . ' aktif</small>' : '' ?></td>
            <td class="r num<?= (int) $r['risk_score'] >= 50 ? ' bad' : '' ?>"><?= (int) $r['risk_score'] ?></td>
            <td class="actions"><a class="btn btn--sm" href="<?= e($link(['id' => (int) $r['id']])) ?>">Detail</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php
          $basePath = '/penyewa';
          include dirname(__DIR__) . '/partials/pagination.php';
      } ?>
    </div>

    <?php if ($isNew) { ?>
    <section class="panel">
      <div class="panel__head"><h2>Daftarkan penyewa</h2></div>
      <form class="panel__body form" id="renter-form" data-api="/api/renters" data-method="POST" data-redirect="/penyewa?id={id}" data-toast="Penyewa terdaftar" novalidate>
        <p class="notice notice--danger" data-form-error hidden role="alert"></p>
        <div class="form-grid">
          <label class="field span-2"><span class="field__label">Nama lengkap (sesuai KTP)</span>
            <input class="input" name="name" autocomplete="off" required autofocus>
            <span class="field__error" data-error-for="name" hidden></span></label>
          <label class="field span-2"><span class="field__label">NIK</span>
            <input class="input input--mono" name="nik" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="16 digit" required>
            <span class="field__hint">Disimpan terenkripsi. Di layar tampil tersamar.</span>
            <span class="field__error" data-error-for="nik" hidden></span></label>
          <label class="field span-2"><span class="field__label">Nomor KK (opsional)</span>
            <input class="input input--mono" name="kk" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="16 digit">
            <span class="field__error" data-error-for="kk" hidden></span></label>
          <label class="field"><span class="field__label">Tanggal lahir</span>
            <input class="input" type="date" name="birth_date" required>
            <span class="field__error" data-error-for="birth_date" hidden></span></label>
          <fieldset class="field"><legend class="field__label">Jenis kelamin</legend>
            <div class="btn-row">
              <label class="check"><input type="radio" name="gender" value="L" required>Laki-laki</label>
              <label class="check"><input type="radio" name="gender" value="P">Perempuan</label>
            </div>
            <span class="field__error" data-error-for="gender" hidden></span></fieldset>
          <?php $ktpValues = [];
        include dirname(__DIR__) . '/partials/ktp-fields.php'; ?>
          <label class="field"><span class="field__label">No HP / WhatsApp</span>
            <input class="input" name="phone" inputmode="tel" autocomplete="off" placeholder="0812…" required>
            <span class="field__error" data-error-for="phone" hidden></span></label>
          <label class="field"><span class="field__label">SIM C berlaku s.d.</span>
            <input class="input" type="date" name="sim_valid_until">
            <span class="field__error" data-error-for="sim_valid_until" hidden></span></label>
          <div class="field span-2">
            <label class="check"><input type="checkbox" name="selfie">Foto selfie penyewa cocok dengan foto di KTP (dicek petugas).</label>
            <span class="field__error" data-error-for="selfie" hidden></span>
          </div>
        </div>

        <section class="verify" aria-live="polite" data-verify>
          <div class="verify__result"><h3>Hasil verifikasi</h3><span class="pill pill--off" data-verify-result>Belum lengkap</span></div>
          <div data-verify-rules><p class="muted">Isi NIK, tanggal lahir, jenis kelamin, dan no HP. Cek R1–R3 berjalan otomatis.</p></div>
        </section>

        <div class="btn-row">
          <button class="btn btn--primary" type="submit">Simpan penyewa</button>
          <a class="btn btn--text" href="/penyewa">Batal</a>
        </div>
      </form>
    </section>
    <?php } elseif ($detail !== null) {
        $d = $detail;
        [$pc, $pl] = $verif[$d['verification']] ?? ['off', $d['verification']]; ?>
    <section class="panel">
      <div class="panel__head"><h2><?= e($d['name']) ?></h2><span class="mono muted"><?= e($d['code']) ?></span>
        <a class="btn btn--text btn--sm push" href="<?= e($link([])) ?>" aria-label="Tutup detail"><?= icon('x', 'icon--sm') ?></a></div>
      <div class="panel__body form">
        <div class="btn-row">
          <?php if ((bool) $d['blacklisted']) { ?><span class="pill pill--critical"><?= icon('ban', 'icon--sm') ?>Blacklist</span><?php } ?>
          <span class="pill pill--<?= $pc ?>"><?= e($pl) ?></span>
          <?php if ($d['nik_needs_refill'] ?? false) { ?><span class="pill pill--warn">NIK perlu diisi ulang</span><?php } ?>
          <span class="muted">Skor risiko <b class="num<?= (int) $d['risk_score'] >= 50 ? ' bad' : '' ?>"><?= (int) $d['risk_score'] ?></b></span>
        </div>
        <?php if (($d['verification_note'] ?? '') !== '') { ?>
          <p class="notice<?= (bool) $d['blacklisted'] || $d['verification'] === 'ditolak' ? ' notice--danger' : ($d['verification'] === 'perlu_cek_manual' ? ' notice--warn' : '') ?>"><?= e($d['verification_note']) ?></p>
        <?php } ?>
        <dl class="dl">
          <dt>NIK</dt><dd class="mono" data-secret="nik"><?= e($d['nik_masked']) ?></dd>
          <dt>No KK</dt><dd class="mono" data-secret="kk"><?= $d['kk_masked'] !== null ? e($d['kk_masked']) : '<span class="muted">-</span>' ?></dd>
          <dt>No HP</dt><dd class="mono"><?= e($d['phone_masked']) ?></dd>
          <dt>Lahir</dt><dd><?= e((new DateTimeImmutable($d['birth_date']))->format('d/m/Y')) ?> · <?= $d['gender'] === 'P' ? 'Perempuan' : 'Laki-laki' ?></dd>
          <dt>SIM C</dt><dd><?= $d['sim_valid_until'] !== null ? 's.d. ' . e((new DateTimeImmutable($d['sim_valid_until']))->format('d/m/Y')) : '<span class="muted">-</span>' ?></dd>
          <?php foreach (['address_ktp' => 'Alamat KTP', 'rt_rw' => 'RT/RW', 'kel_desa' => 'Kel/Desa', 'kecamatan' => 'Kecamatan', 'religion' => 'Agama', 'occupation' => 'Pekerjaan'] as $k => $label) {
              if ($d[$k] !== '') { ?>
          <dt><?= e($label) ?></dt><dd><?= e($d[$k]) ?></dd>
          <?php }
              } ?>
          <dt>Terdaftar</dt><dd><?= e(wib($d['created_at'], 'd M Y')) ?></dd>
        </dl>

        <?php if (!($d['nik_needs_refill'] ?? false) || $d['kk_masked'] !== null) { ?>
        <div class="btn-row">
          <button class="btn btn--sm" type="button" data-reveal="/api/admin/renters/<?= (int) $d['id'] ?>/reveal">Tampilkan NIK/KK</button>
          <span class="muted" data-reveal-note hidden>Disembunyikan lagi dalam 60 detik.</span>
        </div>
        <?php } ?>

        <details class="danger-zone"<?= ($d['nik_needs_refill'] ?? false) ? ' open' : '' ?>>
          <summary class="btn"><?= icon('pencil') ?>Lengkapi identitas</summary>
          <form class="form" data-api="/api/admin/renters/<?= (int) $d['id'] ?>/identity" data-redirect="reload" data-toast="Identitas disimpan" novalidate>
            <p class="notice notice--danger" data-form-error hidden role="alert"></p>
            <div class="form-grid">
              <label class="field span-2"><span class="field__label">NIK</span>
                <input class="input input--mono" name="nik" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="Kosongkan bila tidak diubah">
                <span class="field__error" data-error-for="nik" hidden></span></label>
              <label class="field span-2"><span class="field__label">Nomor KK</span>
                <input class="input input--mono" name="kk" inputmode="numeric" maxlength="20" autocomplete="off" placeholder="Kosongkan bila tidak diubah">
                <span class="field__error" data-error-for="kk" hidden></span></label>
              <?php $ktpValues = $d;
        include dirname(__DIR__) . '/partials/ktp-fields.php'; ?>
            </div>
            <button class="btn btn--primary" type="submit">Simpan identitas</button>
          </form>
        </details>

        <?php if ($d['verification'] === 'lolos' && !(bool) $d['blacklisted']) { ?>
          <a class="btn btn--primary" href="/sewa?baru=1&amp;renter=<?= (int) $d['id'] ?>"><?= icon('receipt') ?>Buat sewa</a>
        <?php } ?>

        <?php if (!(bool) $d['blacklisted'] && $d['verification'] !== 'lolos') { ?>
        <form class="form" data-api="/api/admin/renters/<?= (int) $d['id'] ?>/verify" data-method="POST" data-redirect="reload" data-toast="Keputusan verifikasi disimpan" novalidate>
          <h3>Keputusan Verifikasi Manual</h3>
          <p class="notice notice--danger" data-form-error hidden role="alert"></p>
          <label class="field"><span class="field__label">Keputusan</span>
            <select class="select" name="decision" required>
              <option value="lolos">Setujui (Lolos verifikasi)</option>
              <option value="perlu_perbaikan">Minta perbaikan data/dokumen</option>
              <option value="ditolak">Tolak pendaftaran</option>
            </select></label>
          <label class="field"><span class="field__label">Alasan pemeriksaan (min 5 karakter)</span>
            <input class="input" name="reason" required placeholder="mis. Identitas dan data penyewa sudah diperiksa.">
            <span class="field__error" data-error-for="reason" hidden></span></label>
          <button class="btn btn--primary" type="submit"><?= icon('check') ?>Simpan keputusan verifikasi</button>
        </form>
        <?php } ?>

        <?php if ($canDocs) { ?>
        <h3>Lampiran</h3>
        <?php if ($documents === []) { ?><p class="muted">Belum ada lampiran.</p><?php } else { ?>
        <table class="table table--compact">
          <thead><tr><th>Jenis</th><th>Diunggah</th><th class="r">Ukuran</th><th></th></tr></thead>
          <tbody><?php foreach ($documents as $doc) {
              $name = $doc['label'] ?? \MotoGuard\Repo\DocumentRepo::TYPES[$doc['document_type']]; ?>
            <tr><td><?= e($name) ?><?= $doc['mime_type'] === 'application/pdf' ? ' <span class="muted">PDF</span>' : '' ?></td>
              <td class="mono muted"><?= e(wib($doc['uploaded_at'], 'd/m/y H:i')) ?></td>
              <td class="r num"><?= (int) ceil($doc['file_size_bytes'] / 1024) ?> KB</td>
              <td class="actions"><button class="btn btn--sm" type="button" data-doc="/api/admin/documents/<?= (int) $doc['id'] ?>/content">Lihat</button>
                <?php if ($isAdmin) { ?><button class="btn btn--sm btn--danger" type="button" data-action="/api/admin/documents/<?= (int) $doc['id'] ?>/delete" data-confirm="Hapus lampiran <?= e($name) ?>?" data-redirect="reload" data-toast="Lampiran dihapus">Hapus</button><?php } ?></td></tr>
          <?php } ?></tbody>
        </table>
        <?php } ?>
        <form class="form" data-upload="/api/admin/renters/<?= (int) $d['id'] ?>/documents" novalidate>
          <p class="notice notice--danger" data-form-error hidden role="alert"></p>
          <div class="form-grid">
            <label class="field"><span class="field__label">Jenis lampiran</span>
              <select class="select" name="document_type">
                <?php foreach (\MotoGuard\Repo\DocumentRepo::TYPES as $k => $label) { ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php } ?>
              </select>
              <span class="field__error" data-error-for="document_type" hidden></span></label>
            <label class="field"><span class="field__label">Nama (untuk Lainnya)</span>
              <input class="input" name="label" maxlength="80" autocomplete="off" placeholder="mis. Kartu mahasiswa"></label>
            <label class="field span-2"><span class="field__label">Berkas</span>
              <input class="input" type="file" name="file" accept="image/jpeg,image/png,image/webp,application/pdf" required>
              <span class="field__hint">JPG, PNG, WebP, atau PDF, maksimal 5 MB.</span>
              <span class="field__error" data-error-for="file" hidden></span></label>
          </div>
          <button class="btn" type="submit">Unggah lampiran</button>
        </form>
        <?php } ?>

        <h3>Riwayat sewa</h3>
        <?php if ($history === []) { ?><p class="muted">Belum pernah menyewa.</p><?php } else { ?>
        <table class="table table--compact">
          <thead><tr><th>Mulai</th><th>Unit</th><th>Status</th><th class="r">Total</th></tr></thead>
          <tbody><?php foreach ($history as $h) { ?>
            <tr title="<?= e($h['code']) ?>"><td class="mono muted"><?= e(wib($h['start_at'], 'd/m/y')) ?></td><td><span class="plate"><?= e($h['plate']) ?></span></td>
              <td><span class="pill pill--<?= $rentalPill[$h['status']] ?? 'off' ?>"><?= e(ucfirst((string) $h['status'])) ?></span></td>
              <td class="r num"><?= (int) $h['total'] > 0 ? rupiah((int) $h['total']) : '-' ?></td></tr>
          <?php } ?></tbody>
        </table>
        <?php } ?>

        <?php if ($risk !== []) { ?>
        <h3>Catatan risiko</h3>
        <ul class="checklist"><?php foreach ($risk as $ev) { ?>
          <li><span class="num bad">+<?= (int) $ev['points'] ?></span><span><?= e(\MotoGuard\Domain\RiskLabels::label((string) $ev['kind'])) ?><?= $ev['rental_code'] !== null ? ' · <span class="mono muted">' . e($ev['rental_code']) . '</span>' : '' ?></span></li>
        <?php } ?></ul>
        <?php } ?>

        <div class="btn-row">
        <?php if ((bool) $d['blacklisted']) { ?>
          <button class="btn" type="button" data-action="/api/renters/<?= (int) $d['id'] ?>/blacklist" data-body='{"on":false}' data-confirm="Cabut <?= e($d['name']) ?> dari blacklist?" data-redirect="reload" data-toast="Blacklist dicabut">Cabut blacklist</button>
        <?php } else { ?>
          <details class="danger-zone">
            <summary class="btn btn--danger"><?= icon('ban') ?>Masukkan blacklist</summary>
            <form class="form" data-api="/api/renters/<?= (int) $d['id'] ?>/blacklist" data-redirect="reload" data-toast="Penyewa masuk blacklist" novalidate>
              <input type="hidden" name="on" value="1">
              <label class="field"><span class="field__label">Alasan</span>
                <input class="input" name="reason" placeholder="mis. Motor dibawa keluar kota tanpa izin.">
                <span class="field__error" data-error-for="reason" hidden></span></label>
              <button class="btn btn--danger" type="submit">Simpan blacklist</button>
            </form>
          </details>
        <?php } ?>
        </div>
      </div>
    </section>
    <?php } ?>
  </div>
  <?php if ($detail !== null) { ?>
  <dialog class="dialog" data-reauth aria-labelledby="reauth-title">
    <form class="form" method="dialog">
      <h2 id="reauth-title">Konfirmasi ulang</h2>
      <p class="muted">Data identitas hanya bisa dibuka setelah akun dipastikan masih Anda.</p>
      <p class="notice notice--danger" data-reauth-error hidden role="alert"></p>
      <label class="field"><span class="field__label">Kata sandi</span>
        <input class="input" type="password" name="password" autocomplete="current-password" required></label>
      <label class="field"><span class="field__label">Kode MFA (bila akun memakai MFA)</span>
        <input class="input input--mono" name="mfa_code" inputmode="numeric" autocomplete="one-time-code"></label>
      <div class="btn-row">
        <button class="btn btn--primary" type="submit">Lanjutkan</button>
        <button class="btn btn--text" type="button" data-reauth-cancel>Batal</button>
      </div>
    </form>
  </dialog>
  <?php } ?>
</main>
