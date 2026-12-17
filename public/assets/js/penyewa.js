// Verifikasi penyewa R1–R3 live: setiap isian berubah → POST /api/renters/check (debounce 300 ms).
import { api, esc, icon } from './app.js';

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
        <div class="rule__head">${icon(r.ok ? 'circle-check' : 'alert-circle', r.ok ? 'ok' : 'bad')}
          <span class="mono">${esc(r.rule)}</span> ${esc(r.title)}</div>
        <ul class="checklist">${r.checks.map((c) => `
          <li>${icon(c.ok ? 'check' : 'x', `icon--sm ${c.ok ? 'ok' : 'bad'}`)}<span>${esc(c.message)}</span></li>`).join('')}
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
}
