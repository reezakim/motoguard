<?php

declare(strict_types=1);
/**
 * Bilah aksi pilih banyak di atas tabel. Muncul setelah ada baris dicentang (bulk.js).
 *
 * @var string $bulkId   id bilah, dirujuk tabel lewat data-bulk
 * @var string $bulkNoun kata benda untuk pesan, mis. "penyewa"
 * @var list<array{label: string, url: string, icon: string, title: string, note: string, danger?: bool}> $bulkActions
 */
?>
<div class="bulkbar" id="<?= e($bulkId) ?>" data-bulk-noun="<?= e($bulkNoun) ?>" role="region" aria-label="Aksi untuk baris terpilih" hidden>
  <span class="bulkbar__count"><b data-bulk-count>0</b> dipilih</span>
  <?php foreach ($bulkActions as $a) { ?>
  <button class="btn btn--sm<?= ($a['danger'] ?? false) ? ' btn--danger' : '' ?>" type="button"
    data-bulk-run="<?= e($a['url']) ?>" data-bulk-title="<?= e($a['title']) ?>" data-bulk-note="<?= e($a['note']) ?>"<?= ($a['danger'] ?? false) ? ' data-bulk-confirm' : '' ?>><?= icon($a['icon'], 'icon--sm') ?><?= e($a['label']) ?></button>
  <?php } ?>
  <button class="btn btn--text btn--sm" type="button" data-bulk-clear>Batal pilih</button>
</div>
