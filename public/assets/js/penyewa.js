// Verifikasi penyewa R1–R3 live: setiap isian berubah → POST /api/renters/check (debounce 300 ms).
import { api, ApiError, esc, icon, showFieldErrors, toast } from './app.js';

const form = document.getElementById('renter-form');
if (form) {
  const rulesEl = form.querySelector('[data-verify-rules]');
  const resultEl = form.querySelector('[data-verify-result]');
  const RESULT = {
    lolos: ['ok', 'Lolos'],
    perlu_cek_manual: ['warn', 'Perlu cek manual'],
    ditolak: ['danger', 'Ditolak'],
  };
  let timer = 0;
  let seq = 0;

  const payload = () => ({
    nik: form.elements.nik.value,
    birth_date: form.elements.birth_date.value,
    gender: form.querySelector('input[name="gender"]:checked')?.value ?? '',
    phone: form.elements.phone.value,
    selfie: form.elements.selfie.checked,
  });

  const render = (data) => {
    const [cls, label] = RESULT[data.result] ?? ['off', data.result];
    resultEl.className = `pill pill--${cls}`;
    resultEl.textContent = label;
    rulesEl.innerHTML = data.rules.map((r) => `
      <div class="rule">
        <div class="rule__head">${r.warn ? icon('alert-triangle', 'warn') : icon(r.ok ? 'circle-check' : 'alert-circle', r.ok ? 'ok' : 'bad')}
          <span class="mono">${esc(r.rule)}</span> ${esc(r.title)}</div>
        <ul class="checklist">${r.checks.map((c) => `
          <li>${c.warn ? icon('alert-triangle', 'icon--sm warn') : icon(c.ok ? 'check' : 'x', `icon--sm ${c.ok ? 'ok' : 'bad'}`)}<span>${esc(c.message)}</span></li>`).join('')}
        </ul>
      </div>`).join('');
    const dup = data.duplicate;
    if (dup) {
      rulesEl.insertAdjacentHTML('afterbegin', `<p class="notice notice--danger">NIK ini sudah terdaftar. <a href="/penyewa?id=${Number(dup.id)}">Buka ${esc(dup.code)} (${esc(dup.name)})</a></p>`);
    }
  };

  const run = async () => {
    const body = payload();
    if (body.nik.replace(/\D/g, '') === '' && body.phone === '') return;
    const mine = ++seq;
    try {
      const data = await api('/api/renters/check', { method: 'POST', body });
      if (mine === seq) render(data);
    } catch {
      if (mine === seq) rulesEl.innerHTML = '<p class="notice notice--warn">Cek verifikasi gagal dimuat. Isian tetap divalidasi saat disimpan.</p>';
    }
  };

  form.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 300); });
  form.addEventListener('change', () => { clearTimeout(timer); timer = setTimeout(run, 100); });

  // Simpan baru aktif setelah petugas menyatakan sudah mencocokkan wajah (R1).
  const agree = form.elements.selfie;
  const save = form.querySelector('[type="submit"]');
  const reason = form.querySelector('[data-save-reason]');
  const gate = () => { save.disabled = !agree.checked; reason.hidden = agree.checked; };
  agree.addEventListener('change', gate);
  gate();
}

// ---- konfirmasi ulang + buka NIK/KK ----
const dialog = document.querySelector('[data-reauth]');

/** Buka dialog; true setelah server menerima, false bila dibatalkan. */
const askReauth = () => new Promise((resolve) => {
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
const guarded = async (action) => {
  try {
    return await action();
  } catch (err) {
    if (err.code !== 'REAUTH_REQUIRED' && err.code !== 'MFA_REQUIRED') throw err;
    return (await askReauth()) ? action() : null;
  }
};

const revealBtn = document.querySelector('[data-reveal]');
if (revealBtn) {
  const note = document.querySelector('[data-reveal-note]');
  revealBtn.addEventListener('click', async () => {
    revealBtn.disabled = true;
    try {
      const data = await guarded(() => api(revealBtn.dataset.reveal, { method: 'POST' }));
      if (!data) { revealBtn.disabled = false; return; }
      const cells = [...document.querySelectorAll('[data-secret]')];
      const masked = cells.map((c) => c.innerHTML);
      cells.forEach((c) => { if (data[c.dataset.secret]) c.textContent = data[c.dataset.secret]; });
      note.hidden = false;
      setTimeout(() => {
        cells.forEach((c, i) => { c.innerHTML = masked[i]; });
        note.hidden = true;
        revealBtn.disabled = false;
      }, data.hide_after_sec * 1000);
    } catch (err) {
      toast(err.message || 'Gagal membuka data', 'danger');
      revealBtn.disabled = false;
    }
  });
}

// ---- lampiran: unggah (multipart) dan pratinjau di tab baru ----
const uploadForm = document.querySelector('[data-upload]');
if (uploadForm) {
  uploadForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = uploadForm.querySelector('[type="submit"]');
    const summary = uploadForm.querySelector('[data-form-error]');
    const body = new FormData(uploadForm);
    const file = uploadForm.elements.file.files[0];
    // Nama asli (mis. "WhatsApp Image ... 10.00.00.jpeg") tidak disimpan; kirim nama netral berekstensi sama.
    if (file) body.set('file', file, `lampiran.${file.name.split('.').pop()}`);
    btn.disabled = true;
    summary.hidden = true;
    try {
      const res = await fetch(uploadForm.dataset.upload, {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (!res.ok) throw new ApiError(res.status, data);
      location.reload();
    } catch (err) {
      const fields = err.fields ?? {};
      showFieldErrors(uploadForm, fields);
      summary.textContent = err instanceof ApiError ? (Object.values(fields)[0] ?? err.message) : 'Unggahan gagal. Periksa koneksi lalu coba lagi.';
      summary.hidden = false;
      btn.disabled = false;
    }
  });
}

document.querySelectorAll('[data-doc]').forEach((btn) => btn.addEventListener('click', async () => {
  try {
    const { fresh } = await api('/api/auth/reauth');
    if (!fresh && !(await askReauth())) return;
    window.open(btn.dataset.doc, '_blank', 'noopener');
  } catch (err) {
    toast(err.message || 'Gagal membuka lampiran', 'danger');
  }
}));

// ---- hapus penyewa (admin): ketik kode, konfirmasi ulang kata sandi bila perlu ----
const delForm = document.querySelector('[data-delete-renter]');
if (delForm) {
  delForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = delForm.querySelector('[type="submit"]');
    const summary = delForm.querySelector('[data-form-error]');
    summary.hidden = true;
    showFieldErrors(delForm, {});
    btn.disabled = true;
    try {
      const body = { confirm: delForm.elements.confirm.value };
      const data = await guarded(() => api(delForm.dataset.deleteRenter, { method: 'POST', body }));
      if (!data) return;
      location.href = `/penyewa?dihapus=${data.mode}`;
    } catch (err) {
      showFieldErrors(delForm, err.fields ?? {});
      if (!err.fields || Object.keys(err.fields).length === 0) {
        summary.textContent = err.message || 'Gagal menghapus. Coba lagi.';
        summary.hidden = false;
      }
    } finally {
      btn.disabled = false;
    }
  });
}
