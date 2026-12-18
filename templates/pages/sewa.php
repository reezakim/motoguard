<?php

declare(strict_types=1);

use MotoGuard\Controllers\RentalController;

/**
 * @var list<array<string, mixed>> $rentals
 * @var array<string, int> $counts
 * @var string $filter
 * @var string $q
 * @var DateTimeImmutable $now
 * @var bool $isNew
 * @var array<string, mixed>|null $detail
 * @var array{base: int, zone: int, late: int, late_hours: int, total: int, final: bool} $estimate
 * @var array<string, mixed> $form
 * @var list<array<string, mixed>> $renters
 * @var list<array<string, mixed>> $units
 * @var list<array<string, mixed>> $zones
 * @var array<string, mixed>|null $ret
 * @var bool $tracking
 * @var array<string, mixed>|null $phone
 * @var array<string, mixed>|null $position
 * @var array{url: string, qr: string, whatsapp: string}|null $setup
 */
$ret ??= null;
$utc = static fn(string $s): DateTimeImmutable => RentalController::utc($s);
$statusPill = static function (array $r) use ($now, $utc): string {
    if ($r['status'] === 'aktif' && $utc($r['end_at']) < $now) {
        return '<span class="pill pill--danger">' . icon('clock', 'icon--sm') . 'Telat</span>';
    }

    return match ($r['status']) {
        'aktif' => '<span class="pill pill--move">Aktif</span>',
        'dipesan' => '<span class="pill pill--off">Dipesan</span>',
        'selesai' => '<span class="pill pill--ok">Selesai</span>',
        default => '<span class="pill pill--off">Batal</span>',
    };
};
$payPill = ['belum' => 'warn', 'sebagian' => 'warn', 'lunas' => 'ok'];
$showPanel = $isNew || $detail !== null;
$link = static fn(array $over): string => '/sewa?' . http_build_query(array_filter($over + ['f' => $filter, 'q' => $q], static fn($v) => $v !== '' && $v !== 'berjalan'));
$dur = static function (DateTimeImmutable $a, DateTimeImmutable $b): string {
    $m = intdiv(max(0, $b->getTimestamp() - $a->getTimestamp()), 60);
    $d = intdiv($m, 1440);
    $h = intdiv($m % 1440, 60);

    return ($d > 0 ? $d . ' hr ' : '') . $h . ' j' . ($d === 0 ? ' ' . ($m % 60) . ' m' : '');
};
?>
<main class="page" id="main">
  <div class="page-head">
    <h1>Sewa</h1>
    <a class="btn btn--primary" href="/sewa?baru=1"><?= icon('plus') ?>Buat sewa</a>
    <p class="sub">Penyewa harus lolos R1–R3 dan unit tidak bentrok. Mengaktifkan sewa membuat unit berstatus disewa.</p>
  </div>
  <form class="filters" method="get" action="/sewa">
    <label class="search"><span class="sr-only">Cari transaksi</span><?= icon('search', 'icon--sm') ?>
      <input class="input" type="search" name="q" value="<?= e($q) ?>" placeholder="Kode, nama, atau plat"></label>
    <label class="field"><span class="sr-only">Status sewa</span>
      <select class="select" name="status" aria-label="Status sewa">
        <?php foreach (RentalController::STATUS_FILTERS as $k => $label) { ?>
          <option value="<?= e($k) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select></label>
    <label class="field"><span class="sr-only">Dari tanggal</span>
      <input class="input" type="date" name="from" value="<?= e($from ?? '') ?>" title="Dari tanggal mulai"></label>
    <label class="field"><span class="sr-only">Sampai tanggal</span>
      <input class="input" type="date" name="to" value="<?= e($to ?? '') ?>" title="Sampai tanggal mulai"></label>
    <button class="btn" type="submit">Filter</button>
    <?php if ($filter !== 'semua' || $q !== '' || ($from ?? '') !== '' || ($to ?? '') !== '') { ?>
      <a class="btn btn--sm" href="/sewa">Reset</a>
    <?php } ?>
  </form>

  <div class="<?= $showPanel ? 'split' : '' ?>">
    <div class="table-wrap">
      <?php if ($rentals === []) { ?>
        <div class="empty"><?= icon('receipt') ?><?= $q !== '' || $filter !== 'semua' || ($from ?? '') !== '' || ($to ?? '') !== '' ? 'Tidak ada transaksi yang cocok dengan filter ini.' : 'Belum ada transaksi sewa.' ?></div>
      <?php } else { ?>
      <?php if (($user['role'] ?? '') === 'admin') {
          $bulkId = 'bulk-sewa';
          $bulkNoun = 'sewa';
          $bulkActions = [['label' => 'Hapus', 'url' => '/api/rentals/bulk-delete', 'icon' => 'trash', 'danger' => true, 'title' => 'Hapus {n} transaksi sewa?',
              'note' => 'Transaksi, posisi HP, dan alertnya ikut terhapus permanen, termasuk catatan biayanya. Skor risiko penyewa tidak berubah. Sewa yang masih berjalan dilewati.']];
          include dirname(__DIR__) . '/partials/bulk-bar.php';
      } ?>
      <table class="table"<?= ($user['role'] ?? '') === 'admin' ? ' data-bulk="bulk-sewa"' : '' ?>>
        <thead><tr><?php if (($user['role'] ?? '') === 'admin') { ?><th class="sel"><input type="checkbox" data-bulk-all aria-label="Pilih semua di halaman ini"></th><?php } ?><th>Kode</th><th>Unit</th><th>Penyewa</th><th>Mulai</th><th>Kembali</th><th>Status</th><th class="r hide-split">Total</th><th class="hide-split">Bayar</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rentals as $r) {
            $late = $r['status'] === 'aktif' && $utc($r['end_at']) < $now; ?>
          <tr<?= $detail !== null && (int) $detail['id'] === (int) $r['id'] ? ' aria-current="true"' : '' ?>>
            <?php if (($user['role'] ?? '') === 'admin') { ?><td class="sel"><input type="checkbox" data-bulk-id="<?= (int) $r['id'] ?>" data-bulk-label="<?= e($r['code']) ?>" aria-label="Pilih <?= e($r['code']) ?>"></td><?php } ?>
            <td class="mono"><?= e($r['code']) ?></td>
            <td><span class="plate"><?= e($r['plate']) ?></span></td>
            <td><?= e($r['renter_name']) ?></td>
            <td class="mono muted"><?= e(wib($r['start_at'], 'd/m H:i')) ?></td>
            <td class="mono<?= $late ? ' bad' : ' muted' ?>"><?= e(wib($r['returned_at'] ?? $r['end_at'], 'd/m H:i')) ?></td>
            <td><?= $statusPill($r) ?></td>
            <td class="r num hide-split"><?= rupiah((int) $r['total']) ?></td>
            <td class="hide-split"><span class="pill pill--<?= $payPill[$r['payment']] ?? 'off' ?>"><?= e(RentalController::PAYMENTS[$r['payment']] ?? $r['payment']) ?></span></td>
            <td class="actions"><a class="btn btn--sm" href="<?= e($link(['id' => (int) $r['id']])) ?>">Detail</a></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php
          $basePath = '/sewa';
          $queryParams = array_filter([
              'status' => $filter !== 'semua' ? $filter : '',
              'q' => $q,
              'from' => (string) ($from ?? ''),
              'to' => (string) ($to ?? ''),
          ], static fn(string $v): bool => $v !== '');
          include dirname(__DIR__) . '/partials/pagination.php';
      } ?>
    </div>

    <?php if ($isNew) { ?>
    <section class="panel">
      <div class="panel__head"><h2>Buat sewa</h2></div>
      <form class="panel__body form" id="rental-form" data-api="/api/rentals" data-method="POST" data-redirect="/sewa?id={id}" data-toast="Sewa tersimpan" novalidate>
        <p class="notice notice--danger" data-form-error hidden role="alert"></p>
        <div class="form-grid">
          <label class="field span-2"><span class="field__label">Penyewa</span>
            <select class="select" name="renter_id" required>
              <option value="">Pilih penyewa…</option>
              <?php foreach ($renters as $r) { ?>
                <option value="<?= (int) $r['id'] ?>"<?= $r['block'] !== null ? ' disabled' : '' ?><?= (int) $form['renter_id'] === (int) $r['id'] && $r['block'] === null ? ' selected' : '' ?>><?= e($r['code'] . ' · ' . $r['name'] . ($r['block'] !== null ? ', ' . $r['block'] : '')) ?></option>
              <?php } ?>
            </select>
            <span class="field__hint">Penyewa yang gagal R1–R3 tidak bisa dipilih. <a href="/penyewa?baru=1">Daftarkan penyewa baru</a>.</span>
            <span class="field__error" data-error-for="renter_id" hidden></span></label>
          <label class="field"><span class="field__label">Mulai</span>
            <input class="input" type="datetime-local" name="start" value="<?= e($form['start']) ?>" step="900" required>
            <span class="field__error" data-error-for="start" hidden></span></label>
          <label class="field"><span class="field__label">Kembali</span>
            <input class="input" type="datetime-local" name="end" value="<?= e($form['end']) ?>" step="900" required>
            <span class="field__error" data-error-for="end" hidden></span></label>
          <label class="field span-2"><span class="field__label">Unit</span>
            <select class="select" name="unit_id" required data-units>
              <option value="">Pilih unit…</option>
              <?php foreach ($units as $u) { ?>
                <option value="<?= (int) $u['id'] ?>" data-rate="<?= (int) $u['daily_rate'] ?>"<?= !$u['available'] ? ' disabled' : '' ?><?= (int) $form['unit_id'] === $u['id'] && $u['available'] ? ' selected' : '' ?>><?= e($u['plate'] . ' · ' . $u['model'] . ' · ' . rupiah($u['daily_rate']) . '/hari' . (!$u['available'] ? ', ' . ($u['reason'] === 'perawatan' ? 'perawatan' : 'bentrok') : '')) ?></option>
              <?php } ?>
            </select>
            <span class="field__hint" data-units-hint><?= count(array_filter($units, static fn($u) => $u['available'])) ?> unit tersedia di rentang ini.</span>
            <span class="field__error" data-error-for="unit_id" hidden></span></label>
          <label class="field"><span class="field__label">Lokasi serah terima (opsional)</span>
            <input class="input" type="text" name="handover_location" placeholder="mis. Cabang Utama MotoGuard" maxlength="255">
            <span class="field__error" data-error-for="handover_location" hidden></span></label>
          <label class="field"><span class="field__label">Pembayaran awal</span>
            <select class="select" name="payment">
              <?php foreach (RentalController::PAYMENTS as $k => $label) { ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php } ?>
            </select></label>
          <div class="field span-2"><label class="check"><input type="checkbox" name="activate" checked>Serahkan unit sekarang (langsung aktif)</label></div>
          <?php if ($tracking) { ?>
          <div class="field span-2"><label class="check"><input type="checkbox" name="track">Lacak HP penyewa (penyewa sudah membaca dan setuju: lokasi, kecepatan, dan baterai HP-nya dikirim lewat Traccar Client selama masa sewa; berhenti saat motor kembali; riwayat dihapus 30 hari setelah sewa selesai)</label>
            <span class="field__error" data-error-for="track" hidden></span></div>
          <?php } ?>
        </div>
        <div class="estimate" data-estimate aria-live="polite">
          <span class="muted">Estimasi</span> <b class="num" data-est-total>-</b> <span class="muted" data-est-detail></span>
        </div>
        <p class="field__hint">Denda keterlambatan: tarif harian / 24 per jam (berdasarkan jadwal kembali). Biaya tambahan lain dicatat manual beserta alasan saat pengembalian.</p>
        <div class="btn-row">
          <button class="btn btn--primary" type="submit">Simpan sewa</button>
          <a class="btn btn--text" href="/sewa">Batal</a>
        </div>
      </form>
    </section>
    <?php } elseif ($detail !== null) {
        $d = $detail;
        $est = $estimate;
        $late = $d['status'] === 'aktif' && $utc($d['end_at']) < $now; ?>
    <section class="panel">
      <div class="panel__head"><h2 class="mono"><?= e($d['code']) ?></h2><?= $statusPill($d) ?>
        <a class="btn btn--text btn--sm push" href="<?= e($link([])) ?>" aria-label="Tutup detail"><?= icon('x', 'icon--sm') ?></a></div>
      <div class="panel__body form">
        <dl class="dl">
          <dt>Unit</dt><dd><span class="plate"><?= e($d['plate']) ?></span> <span class="muted"><?= e($d['model']) ?></span></dd>
          <dt>Penyewa</dt><dd><a href="/penyewa?id=<?= (int) $d['renter_id'] ?>"><?= e($d['renter_name']) ?></a> <span class="mono muted"><?= e($d['phone_masked']) ?></span></dd>
          <dt>Mulai</dt><dd class="mono"><?= e(wib($d['start_at'], 'd/m/Y H:i')) ?></dd>
          <dt>Jadwal kembali</dt><dd class="mono<?= $late ? ' bad' : '' ?>"><?= e(wib($d['end_at'], 'd/m/Y H:i')) ?><?= $late ? ' · telat ' . e($dur($utc($d['end_at']), $now)) : '' ?></dd>
          <?php if ($d['returned_at'] !== null) { ?><dt>Dikembalikan</dt><dd class="mono"><?= e(wib($d['returned_at'], 'd/m/Y H:i')) ?></dd><?php } ?>
          <?php if (($d['handover_location'] ?? null) !== null) { ?><dt>Serah terima</dt><dd><?= e((string) $d['handover_location']) ?></dd><?php } ?>
          <dt>Pembayaran</dt><dd><span class="pill pill--<?= $payPill[$d['payment']] ?? 'off' ?>"><?= e(RentalController::PAYMENTS[$d['payment']] ?? $d['payment']) ?></span></dd>
        </dl>
        <table class="table table--compact fees">
          <tbody>
            <tr><td>Sewa <?= (int) round($est['base'] / max(1, (int) $d['daily_rate'])) ?> hari × <?= rupiah((int) $d['daily_rate']) ?></td><td class="r num"><?= rupiah($est['base']) ?></td></tr>
            <tr><td>Denda telat<?= $est['late_hours'] > 0 ? ' ' . $est['late_hours'] . ' jam' : '' ?></td><td class="r num<?= $est['late'] > 0 ? ' bad' : '' ?>"><?= rupiah($est['late']) ?></td></tr>
            <?php if (($est['extra_fee'] ?? 0) > 0) { ?>
              <tr><td>Biaya tambahan manual<?= ($d['extra_fee_reason'] ?? '') !== '' ? ' (' . e((string) $d['extra_fee_reason']) . ')' : '' ?></td><td class="r num"><?= rupiah((int) $est['extra_fee']) ?></td></tr>
            <?php } ?>
            <tr class="fees__total"><td><?= $est['final'] ? 'Total' : 'Total sementara' ?></td><td class="r num"><?= rupiah($est['total']) ?></td></tr>
          </tbody>
        </table>
        <?php if ($d['status'] === 'dipesan') { ?>
        <form class="form" id="activate-form" data-api="/api/rentals/<?= (int) $d['id'] ?>/activate" data-method="POST" data-redirect="reload" data-toast="Unit diserahkan, sewa aktif" novalidate>
          <p class="notice notice--danger" data-form-error hidden role="alert"></p>
          <?php if ($tracking) { ?>
          <label class="check"><input type="checkbox" name="track">Lacak HP penyewa (penyewa sudah membaca dan setuju: lokasi, kecepatan, dan baterai HP-nya dikirim lewat Traccar Client selama masa sewa; berhenti saat motor kembali; riwayat dihapus 30 hari setelah sewa selesai)</label>
          <?php } ?>
        </form>
        <?php } ?>
        <div class="btn-row">
          <?php if ($d['status'] === 'dipesan') { ?>
            <button class="btn btn--primary" type="submit" form="activate-form"><?= icon('player-play') ?>Serahkan unit</button>
            <button class="btn" type="button" data-action="/api/rentals/<?= (int) $d['id'] ?>/cancel" data-confirm="Batalkan <?= e($d['code']) ?>?" data-redirect="reload" data-toast="Transaksi dibatalkan">Batalkan</button>
          <?php } elseif ($d['status'] === 'aktif' && $ret === null) { ?>
            <a class="btn btn--primary" href="<?= e($link(['id' => (int) $d['id'], 'kembali' => 1])) ?>"><?= icon('flag') ?>Tandai kembali</a>
          <?php } ?>
        </div>
        <?php if ($phone !== null) {
            include dirname(__DIR__) . '/partials/phone-tracking.php';
        } ?>
        <?php if ($ret !== null) { ?>
        <form class="form return" id="return-form" data-api="/api/rentals/<?= (int) $d['id'] ?>/return" data-method="POST" data-redirect="/sewa?id=<?= (int) $d['id'] ?>&amp;f=semua" data-toast="Unit kembali, transaksi selesai" data-preview="/api/rentals/<?= (int) $d['id'] ?>/return-preview" novalidate>
          <h3>Pengembalian &amp; Pemeriksaan Kondisi</h3>
          <p class="notice notice--danger" data-form-error hidden role="alert"></p>
          <div class="form-grid">
            <label class="field"><span class="field__label">Waktu kembali</span>
              <input class="input" type="datetime-local" name="returned_at" value="<?= e(\MotoGuard\Domain\Availability::toLocal($now)) ?>">
              <span class="field__error" data-error-for="returned_at" hidden></span></label>
            <label class="field"><span class="field__label">Pembayaran</span>
              <select class="select" name="payment">
                <?php foreach (RentalController::PAYMENTS as $k => $label) { ?><option value="<?= e($k) ?>"<?= $k === 'lunas' ? ' selected' : '' ?>><?= e($label) ?></option><?php } ?>
              </select>
              <span class="field__error" data-error-for="payment" hidden></span></label>
            <label class="field"><span class="field__label">Kondisi motor</span>
              <select class="select" name="return_condition">
                <?php foreach (\MotoGuard\Rental\Returns::CONDITIONS as $ck => $cl) { ?><option value="<?= e($ck) ?>"><?= e($cl) ?></option><?php } ?>
              </select>
              <span class="field__error" data-error-for="return_condition" hidden></span></label>
            <label class="field"><span class="field__label">Biaya tambahan manual (Rp, opsional)</span>
              <input class="input num" type="number" name="extra_fee" value="0" min="0" step="1000">
              <span class="field__error" data-error-for="extra_fee" hidden></span></label>
            <label class="field span-2"><span class="field__label">Alasan biaya tambahan (wajib jika biaya tambahan &gt; 0)</span>
              <input class="input" type="text" name="extra_fee_reason" placeholder="mis. Penggantian spion pecah" maxlength="500">
              <span class="field__error" data-error-for="extra_fee_reason" hidden></span></label>
            <label class="field span-2"><span class="field__label">Catatan pemeriksaan kondisi</span>
              <input class="input" type="text" name="return_note" placeholder="mis. Bodi baik, helm &amp; STNK lengkap" maxlength="500"></label>
          </div>
          <table class="table table--compact fees" data-ret>
            <tbody>
              <tr><td>Sewa</td><td class="r num" data-k="base"><?= rupiah($ret['base']) ?></td></tr>
              <tr><td>Telat <span class="muted" data-k="late_hours"><?= $ret['late_hours'] > 0 ? $ret['late_hours'] . ' jam' : '' ?></span></td><td class="r num" data-k="late"><?= rupiah($ret['late']) ?></td></tr>
              <tr><td>Biaya tambahan manual</td><td class="r num" data-k="extra_fee"><?= rupiah((int) ($ret['extra_fee'] ?? 0)) ?></td></tr>
              <tr class="fees__total"><td>Total tagihan</td><td class="r num" data-k="total"><?= rupiah($ret['total']) ?></td></tr>
            </tbody>
          </table>
          <div class="risk" data-risk>
            <p><b>Skor risiko (R6):</b> <span class="num" data-k="score"><?= (int) $ret['score_before'] ?> → <?= (int) $ret['score_after'] ?></span></p>
            <ul class="checklist" data-k="risk"><?php foreach ($ret['risk'] as $ev) { ?>
              <li><span class="num bad">+<?= (int) $ev['points'] ?></span><span><?= e(\MotoGuard\Domain\RiskLabels::label($ev['kind'])) ?></span></li>
            <?php } ?></ul>
            <p class="notice notice--danger" data-k="suggest"<?= $ret['suggest_blacklist'] ? '' : ' hidden' ?>>Skor mencapai ambang <?= \MotoGuard\Rules\RiskScore::BLACKLIST_THRESHOLD ?>. Pertimbangkan memasukkan <?= e($d['renter_name']) ?> ke blacklist di halaman <a href="/penyewa?id=<?= (int) $d['renter_id'] ?>">Penyewa</a>.</p>
          </div>
          <div class="btn-row">
            <button class="btn btn--primary" type="submit" data-return-submit><?= icon('check') ?>Selesaikan pengembalian</button>
            <a class="btn btn--text" href="<?= e($link(['id' => (int) $d['id']])) ?>">Batal</a>
          </div>
        </form>
        <dialog class="dialog" data-return-confirm aria-labelledby="rc-title">
          <div class="form">
            <h2 id="rc-title">Selesaikan pengembalian?</h2>
            <p class="muted">Periksa ringkasan. Setelah diselesaikan, unit tersedia lagi dan tagihan dikunci.</p>
            <dl class="dl">
              <dt>Unit</dt><dd><span class="plate"><?= e($d['plate']) ?></span></dd>
              <dt>Penyewa</dt><dd><?= e($d['renter_name']) ?></dd>
              <dt>Kondisi</dt><dd data-rc="condition"></dd>
              <dt>Pembayaran</dt><dd data-rc="payment"></dd>
              <dt>Total tagihan</dt><dd class="num" data-rc="total"></dd>
            </dl>
            <div class="btn-row">
              <button class="btn btn--primary" type="button" data-rc-yes><?= icon('check') ?>Ya, selesaikan</button>
              <button class="btn btn--text" type="button" data-rc-no>Kembali ke formulir</button>
            </div>
          </div>
        </dialog>
        <?php } ?>
      </div>
    </section>
    <?php } ?>
  </div>
</main>
