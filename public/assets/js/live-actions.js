// Tindakan di panel unit: matikan mesin (konfirmasi ketik plat) & hidupkan mesin, dengan status perintah live.
import { api, ApiError, esc, icon, toast } from './app.js';
import { ORDER, runScenario } from './demo-run.js';

const STEPS = [
  ['pending', 'Menunggu perangkat'],
  ['sent', 'Terkirim ke perangkat'],
  ['done', 'Berhasil'],
];
const norm = (s) => String(s ?? '').replace(/\s+/g, '').toUpperCase();

function renderStatus(slot, cmd, label) {
  const idx = cmd.status === 'failed' ? -1 : STEPS.findIndex(([k]) => k === cmd.status);
  slot.innerHTML = `
    <div class="cmd" role="status" aria-live="polite">
      <b>${esc(label)}</b>
      <ol class="cmd__steps">${STEPS.map(([k, t], i) => `
        <li class="${i < idx || cmd.status === 'done' ? 'is-done' : i === idx ? 'is-now' : ''}">${icon(i < idx || cmd.status === 'done' ? 'check' : 'clock', 'icon--sm')}${esc(t)}</li>`).join('')}
      </ol>
      ${cmd.status === 'failed' ? `<p class="notice notice--danger">Perangkat menolak perintah. Coba lagi atau hubungi penyewa.</p>` : ''}
    </div>`;
}

async function follow(slot, cmd, label) {
  renderStatus(slot, cmd, label);
  const started = Date.now();
  while (!['done', 'failed'].includes(cmd.status) && Date.now() - started < 120000) {
    await new Promise((r) => setTimeout(r, 1000));
    if (!slot.isConnected) return;
    try { cmd = (await api(`/api/commands/${cmd.id}`)).command; } catch { /* coba lagi */ }
    renderStatus(slot, cmd, label);
  }
  if (cmd.status === 'done') toast(`${label}: berhasil`);
  else if (cmd.status !== 'failed') slot.insertAdjacentHTML('beforeend', '<p class="muted">Perangkat belum merespons. Perintah dikirim ulang otomatis tiap 30 dtk.</p>');
}

export function extraActions() {
  return [
    {
      key: 'replay',
      visible: (u) => Boolean(u.device_id),
      button: (u) => `<a class="btn" href="/replay?unit=${u.id}&amp;mins=30">${icon('history')}Replay 30 mnt</a>`,
      run() {},
    },
    {
      key: 'engine_cut',
      visible: (u) => Boolean(u.device_id) && !u.engine_cut,
      button: () => `<button class="btn btn--danger" type="button" data-action-key="engine_cut">${icon('engine-off')}Matikan mesin</button>`,
      run(u, btn) {
        const slot = btn.closest('.detail__sec').querySelector('[data-action-slot]');
        slot.innerHTML = `
          <form class="form cmd-confirm" novalidate>
            <p>Motor akan melambat lalu berhenti dalam ±5 dtk. Lakukan hanya bila aman (penyewa tidak di jalan cepat).</p>
            <label class="field"><span class="field__label">Ketik plat <b class="mono">${esc(u.plate)}</b> untuk konfirmasi</span>
              <input class="input input--mono" name="plate" autocomplete="off" spellcheck="false" autofocus>
              <span class="field__error" data-error-for="plate" hidden></span></label>
            <div class="btn-row">
              <button class="btn btn--danger" type="submit" disabled>${icon('engine-off')}Matikan mesin ${esc(u.plate)}</button>
              <button class="btn btn--text" type="button" data-cancel>Batal</button>
            </div>
          </form>`;
        const form = slot.querySelector('form');
        const submit = form.querySelector('[type=submit]');
        form.plate.focus();
        form.plate.addEventListener('input', () => { submit.disabled = norm(form.plate.value) !== norm(u.plate); });
        form.querySelector('[data-cancel]').addEventListener('click', () => { slot.innerHTML = ''; });
        form.addEventListener('submit', async (ev) => {
          ev.preventDefault();
          submit.disabled = true;
          try {
            const res = await api(`/api/units/${u.id}/engine`, { method: 'POST', body: { action: 'cut', plate: form.plate.value } });
            follow(slot, res.command, `Matikan mesin ${u.plate}`);
          } catch (err) {
            const slotErr = form.querySelector('[data-error-for=plate]');
            slotErr.textContent = err instanceof ApiError ? (err.fields?.plate ?? err.message) : 'Koneksi gagal.';
            slotErr.hidden = false;
            submit.disabled = false;
          }
        });
      },
    },
    {
      key: 'engine_restore',
      visible: (u) => Boolean(u.device_id) && u.engine_cut,
      button: () => `<button class="btn" type="button" data-action-key="engine_restore">${icon('engine')}Hidupkan mesin</button>`,
      async run(u, btn) {
        if (!window.confirm(`Izinkan mesin ${u.plate} dihidupkan lagi?`)) return;
        const slot = btn.closest('.detail__sec').querySelector('[data-action-slot]');
        try {
          const res = await api(`/api/units/${u.id}/engine`, { method: 'POST', body: { action: 'restore' } });
          follow(slot, res.command, `Hidupkan mesin ${u.plate}`);
        } catch (err) { toast(err.message || 'Gagal', 'danger'); }
      },
    },
  ];
}

/** Shift+1..6 → skenario demo (unit terpilih, atau otomatis). Hanya bila DEMO_MODE. */
export function initShortcuts({ getSelected, config }) {
  if (!config.demo) return;
  document.addEventListener('keydown', (ev) => {
    if (!ev.shiftKey || ev.ctrlKey || ev.altKey || ev.metaKey) return;
    if (ev.target instanceof Element && ev.target.closest('input, textarea, select, [contenteditable]')) return;
    const m = /^Digit([1-6])$/.exec(ev.code);
    if (!m) return;
    ev.preventDefault();
    const code = ORDER[Number(m[1]) - 1];
    runScenario(code, code === 'reset' ? null : getSelected());
  });
}
