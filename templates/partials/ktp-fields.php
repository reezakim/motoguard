<?php

declare(strict_types=1);
/** @var array<string, mixed> $ktpValues nilai awal isian KTP (kosong saat mendaftar) */
?>
<label class="field span-2"><span class="field__label">Alamat sesuai KTP</span>
  <input class="input" name="address_ktp" maxlength="200" autocomplete="off" value="<?= e((string) ($ktpValues['address_ktp'] ?? '')) ?>">
  <span class="field__error" data-error-for="address_ktp" hidden></span></label>
<?php foreach (['rt_rw' => ['RT/RW', 10], 'kel_desa' => ['Kel/Desa', 80], 'kecamatan' => ['Kecamatan', 80], 'religion' => ['Agama', 30], 'occupation' => ['Pekerjaan', 60]] as $name => [$label, $max]) { ?>
<label class="field<?= $name === 'occupation' ? ' span-2' : '' ?>"><span class="field__label"><?= e($label) ?></span>
  <input class="input" name="<?= e($name) ?>" maxlength="<?= (int) $max ?>" autocomplete="off" value="<?= e((string) ($ktpValues[$name] ?? '')) ?>">
  <span class="field__error" data-error-for="<?= e($name) ?>" hidden></span></label>
<?php } ?>
