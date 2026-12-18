// Pilih banyak di tabel: <table data-bulk="id-bilah"> + <div class="bulkbar" id="id-bilah">.
// Aksi dijalankan di server per baris; yang tidak boleh (mis. sewa aktif) dilewati dengan alasannya.
import { api, ApiError, esc, guarded, toast } from './app.js';

const FLASH = 'mg-bulk-flash';
const RESULT = {
  dihapus: 'dihapus',
  hapus: 'dihapus',
  dianonimkan: 'dianonimkan karena punya riwayat sewa',
  nonaktif: 'dinonaktifkan karena punya riwayat sewa',
  ditangani: 'ditandai ditangani',
};

const flash = sessionStorage.getItem(FLASH);
if (flash) { sessionStorage.removeItem(FLASH); toast(flash); }

const dialog = document.querySelector('[data-bulk-dialog]');

for (const table of document.querySelectorAll('table[data-bulk]')) {
  const bar = document.getElementById(table.dataset.bulk);
  if (bar && dialog) setup(table, bar);
}

function setup(table, bar) {
  const all = table.querySelector('[data-bulk-all]');
  const boxes = () => [...table.querySelectorAll('[data-bulk-id]')];
  const picked = () => boxes().filter((b) => b.checked);
  let last = null;

  const sync = () => {
    const list = boxes();
    const n = picked().length;
    bar.hidden = n === 0;
    bar.querySelector('[data-bulk-count]').textContent = String(n);
    all.checked = n > 0 && n === list.length;
    all.indeterminate = n > 0 && n < list.length;
    for (const b of list) b.closest('tr')?.classList.toggle('is-picked', b.checked);
  };

  all.addEventListener('change', () => { for (const b of boxes()) b.checked = all.checked; sync(); });
  table.addEventListener('click', (ev) => {
    const box = ev.target.closest('[data-bulk-id]');
    if (!box) return;
    // Shift+klik: centang rentang dari kotak terakhir.
    if (ev.shiftKey && last && last !== box) {
      const list = boxes();
      const [a, b] = [list.indexOf(last), list.indexOf(box)].sort((x, y) => x - y);
      for (const x of list.slice(a, b + 1)) x.checked = box.checked;
    }
    last = box;
    sync();
  });
  bar.querySelector('[data-bulk-clear]').addEventListener('click', () => {
    for (const b of boxes()) b.checked = false;
    sync();
    all.focus();
  });
  for (const btn of bar.querySelectorAll('[data-bulk-run]')) {
    btn.addEventListener('click', () => open(btn, bar.dataset.bulkNoun, picked()));
  }
  sync();
}

function open(btn, noun, boxes) {
  const items = boxes.map((b) => ({ id: Number(b.dataset.bulkId), label: b.dataset.bulkLabel }));
  const f = dialog.querySelector('form');
  const danger = btn.hasAttribute('data-bulk-confirm');
  const go = dialog.querySelector('[data-bulk-go]');
  const error = dialog.querySelector('[data-bulk-error]');
  const confirmField = dialog.querySelector('[data-bulk-confirm-field]');
  const cancel = dialog.querySelector('[data-bulk-cancel]');

  f.reset();
  error.hidden = true;
  f.querySelectorAll('[data-error-for]').forEach((e) => { e.hidden = true; });
  dialog.querySelector('[data-bulk-title]').textContent = btn.dataset.bulkTitle.replace('{n}', String(items.length));
  dialog.querySelector('[data-bulk-note]').textContent = btn.dataset.bulkNote;
  const shown = items.slice(0, 8).map((i) => `<li>${esc(i.label)}</li>`).join('');
  dialog.querySelector('[data-bulk-list]').innerHTML = shown + (items.length > 8 ? `<li class="muted">dan ${items.length - 8} lainnya</li>` : '');
  confirmField.hidden = !danger;
  go.hidden = false;
  go.className = `btn ${danger ? 'btn--danger' : 'btn--primary'}`;
  go.textContent = btn.textContent.trim();
  cancel.textContent = 'Batal';
  cancel.onclick = () => dialog.close();
  dialog.onclose = null;

  f.onsubmit = async (ev) => {
    ev.preventDefault();
    error.hidden = true;
    go.disabled = true;
    try {
      const body = { ids: items.map((i) => i.id), confirm: f.elements.confirm.value };
      const res = await guarded(() => api(btn.dataset.bulkRun, { method: 'POST', body }));
      if (!res) return;
      report(noun, res);
    } catch (err) {
      const field = err instanceof ApiError ? err.fields?.confirm : null;
      const slot = f.querySelector('[data-error-for="confirm"]');
      if (field && slot) { slot.textContent = field; slot.hidden = false; f.elements.confirm.focus(); } else {
        error.textContent = err.message;
        error.hidden = false;
      }
    } finally {
      go.disabled = false;
    }
  };
  dialog.showModal();
  (danger ? f.elements.confirm : go).focus();
}

function summary(noun, done) {
  const by = {};
  for (const d of done) by[d.result] = (by[d.result] ?? 0) + 1;
  const parts = Object.entries(by).map(([k, n]) => `${n} ${RESULT[k] ?? k}`);
  return parts.length ? `${noun[0].toUpperCase()}${noun.slice(1)}: ${parts.join(', ')}.` : '';
}

function report(noun, res) {
  const msg = summary(noun, res.done);
  if (res.skipped.length === 0) {
    sessionStorage.setItem(FLASH, msg);
    location.reload();
    return;
  }
  // Ada yang dilewati: tampilkan alasannya dulu, muat ulang setelah ditutup.
  dialog.querySelector('[data-bulk-title]').textContent = `${res.skipped.length} dilewati`;
  dialog.querySelector('[data-bulk-note]').textContent = msg || 'Tidak ada yang diproses.';
  dialog.querySelector('[data-bulk-list]').innerHTML = res.skipped
    .map((s) => `<li><b>${esc(s.label)}</b>: ${esc(s.reason)}</li>`).join('');
  dialog.querySelector('[data-bulk-confirm-field]').hidden = true;
  dialog.querySelector('[data-bulk-go]').hidden = true;
  const cancel = dialog.querySelector('[data-bulk-cancel]');
  cancel.textContent = 'Tutup';
  cancel.focus();
  dialog.onclose = () => location.reload();
}
