// Utilitas bersama: jam WIB, fetch JSON + CSRF, toast, form API generik, format id-ID.
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export const fmt = {
  rp: (n) => 'Rp ' + Math.round(n ?? 0).toLocaleString('id-ID'),
  num: (n, d = 0) => Number(n ?? 0).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }),
  time: (d) => new Date(d).toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':'),
  dateTime: (d) => new Date(d).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':'),
  ago(ms) {
    const s = Math.max(0, Math.round(ms / 1000));
    if (s < 60) return `${s} dtk lalu`;
    if (s < 3600) return `${Math.floor(s / 60)} mnt lalu`;
    if (s < 86400) return `${Math.floor(s / 3600)} jam lalu`;
    return `${Math.floor(s / 86400)} hari lalu`;
  },
  duration(ms) {
    const neg = ms < 0; const m = Math.floor(Math.abs(ms) / 60000);
    const h = Math.floor(m / 60); const d = Math.floor(h / 24);
    const txt = d > 0 ? `${d} hr ${h % 24} jam` : h > 0 ? `${h} jam ${m % 60} mnt` : `${m} mnt`;
    return neg ? `lewat ${txt}` : txt;
  },
};

/** UTC "Y-m-d H:i:s.v" dari DB → Date. */
export const parseUtc = (s) => (s ? new Date(s.replace(' ', 'T') + 'Z') : null);

export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

export const icon = (name, cls = '') => `<svg class="icon ${cls}" aria-hidden="true"><use href="#i-${name}"></use></svg>`;

export class ApiError extends Error {
  constructor(status, body) {
    super(body?.error?.message ?? `HTTP ${status}`);
    this.status = status; this.fields = body?.error?.fields ?? {}; this.code = body?.error?.code;
  }
}

export async function api(url, { method = 'GET', body } = {}) {
  const res = await fetch(url, {
    method,
    headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}), ...(method !== 'GET' ? { 'X-CSRF-Token': csrf() } : {}) },
    body: body ? JSON.stringify(body) : undefined,
    credentials: 'same-origin',
  }).catch(() => { throw new Error('Koneksi terputus. Periksa jaringan Anda.'); });
  if (res.status === 401) { location.href = '/login'; throw new ApiError(401, null); }
  const data = res.headers.get('content-type')?.includes('json') ? await res.json() : null;
  if (!res.ok) throw new ApiError(res.status, data);
  return data;
}

/** Isi `el` dengan pesan gagal + tombol "Coba lagi" yang memanggil `retry`. */
export function showRetry(el, message, retry) {
  el.textContent = '';
  el.append(`${message} `);
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'btn btn--sm';
  b.textContent = 'Coba lagi';
  b.addEventListener('click', () => { b.disabled = true; retry(); });
  el.append(b);
  el.hidden = false;
}

export function toast(msg, kind = '') {
  const box = document.querySelector('[data-toasts]');
  if (!box) return;
  const el = document.createElement('div');
  el.className = 'toast' + (kind ? ` toast--${kind}` : '');
  el.textContent = msg;
  box.append(el);
  setTimeout(() => el.remove(), 4500);
}

/** Dialog konfirmasi ulang (di layout). true setelah server menerima, false bila dibatalkan. */
export const askReauth = () => new Promise((resolve) => {
  const dialog = document.querySelector('[data-reauth]');
  if (!dialog) { resolve(false); return; }
  const f = dialog.querySelector('form');
  const error = dialog.querySelector('[data-reauth-error]');
  let ok = false;
  f.reset();
  error.hidden = true;
  f.onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      const data = await api('/api/auth/reauth', { method: 'POST', body: { password: f.elements.password.value, mfa_code: f.elements.mfa_code.value } });
      document.querySelector('meta[name="csrf-token"]').content = data.csrf;
      ok = true;
      dialog.close();
    } catch (err) {
      error.textContent = Object.values(err.fields ?? {})[0] ?? err.message;
      error.hidden = false;
    }
  };
  dialog.querySelector('[data-reauth-cancel]').onclick = () => dialog.close();
  dialog.onclose = () => resolve(ok);
  dialog.showModal();
});

/** Jalankan aksi; bila server minta konfirmasi ulang, tanyakan lalu ulangi sekali. */
export const guarded = async (action) => {
  try {
    return await action();
  } catch (err) {
    if (err.code !== 'REAUTH_REQUIRED' && err.code !== 'MFA_REQUIRED') throw err;
    return (await askReauth()) ? action() : null;
  }
};

/** Pill status unit/live. */
export const STATE = {
  tersedia: ['ok', 'Tersedia', 'circle-check'],
  disewa: ['move', 'Disewa', 'motorbike'],
  perawatan: ['off', 'Perawatan', 'pencil'],
  nonaktif: ['off', 'Nonaktif', 'ban'],
  parkir: ['off', 'Parkir', 'map-pin'],
  bergerak: ['move', 'Bergerak', 'route'],
  luar_zona: ['danger', 'Luar zona', 'flag'],
  ngebut: ['warn', 'Ngebut', 'gauge'],
  sinyal_hilang: ['danger', 'Sinyal hilang', 'antenna-bars-off'],
  mesin_mati_paksa: ['critical', 'Mesin dimatikan', 'engine-off'],
  telat: ['warn', 'Telat', 'clock'],
};
export const pill = (state) => {
  const [c, label, ic] = STATE[state] ?? ['off', state, 'info-circle'];
  return `<span class="pill pill--${c}">${icon(ic)}${esc(label)}</span>`;
};

// ---- jam WIB di top bar ----
// Sidebar di layar sempit: menu dibuka lewat tombol "Menu", ditutup dengan Escape.
const side = document.querySelector('[data-side]');
const sideBtn = side?.querySelector('[data-side-toggle]');
if (sideBtn) {
  const setOpen = (open) => {
    side.classList.toggle('is-open', open);
    sideBtn.setAttribute('aria-expanded', String(open));
  };
  sideBtn.addEventListener('click', () => setOpen(!side.classList.contains('is-open')));
  side.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape' && side.classList.contains('is-open')) { setOpen(false); sideBtn.focus(); }
  });
}

const clock = document.querySelector('[data-clock]');
if (clock) {
  const tick = () => {
    clock.textContent = new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour12: false }).replaceAll('.', ':') + ' WIB';
  };
  tick(); setInterval(tick, 1000);
}

// ---- form API generik: <form data-api="/api/..." data-method="POST" data-redirect="/x"> ----
function formToJson(form) {
  const out = {};
  for (const el of form.elements) {
    if (!el.name || el.disabled || el.name === '_csrf') continue;
    if (el.type === 'checkbox') out[el.name] = el.checked;
    else if (el.type === 'radio') { if (el.checked) out[el.name] = el.value; }
    else out[el.name] = el.value;
  }
  return out;
}

export function showFieldErrors(form, fields = {}) {
  form.querySelectorAll('[data-error-for]').forEach((e) => { e.textContent = ''; e.hidden = true; });
  form.querySelectorAll('[aria-invalid]').forEach((e) => e.removeAttribute('aria-invalid'));
  let first = null;
  let shown = 0;
  for (const [name, msg] of Object.entries(fields)) {
    const input = form.elements[name];
    const slot = form.querySelector(`[data-error-for="${name}"]`);
    if (input?.setAttribute) { input.setAttribute('aria-invalid', 'true'); first ??= input; }
    if (slot) { slot.textContent = msg; slot.hidden = false; shown++; }
  }
  first?.focus?.();
  return shown;
}

document.addEventListener('submit', async (ev) => {
  const form = ev.target.closest('form[data-api]');
  if (!form) return;
  ev.preventDefault();
  const btn = ev.submitter ?? form.querySelector('[type="submit"]');
  btn?.setAttribute('disabled', '');
  const summary = form.querySelector('[data-form-error]');
  if (summary) summary.hidden = true;
  try {
    const data = await api(form.dataset.api, { method: form.dataset.method ?? 'POST', body: formToJson(form) });
    showFieldErrors(form, {});
    form.dispatchEvent(new CustomEvent('api:success', { detail: data, bubbles: true }));
    if (form.dataset.toast) toast(form.dataset.toast);
    const to = form.dataset.redirect;
    if (to === 'reload') location.reload();
    else if (to) location.href = to.replace('{id}', data?.id ?? '');
  } catch (err) {
    if (err instanceof ApiError) {
      const total = Object.keys(err.fields ?? {}).length;
      const shown = showFieldErrors(form, err.fields);
      // Semua error sudah tampil di bawah kolomnya: ringkasan umum hanya mengulang.
      if (total > 0 && shown === total) return;
      if (summary) { summary.textContent = err.message; summary.hidden = false; } else toast(err.message, 'danger');
    } else toast('Koneksi gagal. Coba lagi.', 'danger');
  } finally {
    btn?.removeAttribute('disabled');
  }
});

// Tombol aksi sederhana: <button data-action="/api/..." data-confirm="..." data-redirect="reload">
document.addEventListener('click', async (ev) => {
  const btn = ev.target.closest('button[data-action]');
  if (!btn) return;
  if (btn.dataset.confirm && !window.confirm(btn.dataset.confirm)) return;
  btn.disabled = true;
  try {
    await api(btn.dataset.action, { method: 'POST', body: btn.dataset.body ? JSON.parse(btn.dataset.body) : {} });
    if (btn.dataset.toast) toast(btn.dataset.toast);
    if (btn.dataset.redirect === 'reload') location.reload();
    else if (btn.dataset.redirect) location.href = btn.dataset.redirect;
  } catch (err) {
    toast(err.message || 'Gagal', 'danger');
  } finally {
    btn.disabled = false;
  }
});
