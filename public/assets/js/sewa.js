// Form sewa: unit tersedia mengikuti rentang (GET /api/availability) + estimasi biaya dasar.
import { api, esc } from './app.js';

const form = document.getElementById('rental-form');
if (form) {
  const unitSel = form.querySelector('[data-units]');
  const hint = form.querySelector('[data-units-hint]');
  const totalEl = form.querySelector('[data-est-total]');
  const detailEl = form.querySelector('[data-est-detail]');
  const rupiah = (n) => `Rp ${Math.round(n).toLocaleString('id-ID')}`;
  let seq = 0;

  const days = () => {
    const a = new Date(form.elements.start.value);
    const b = new Date(form.elements.end.value);
    if (Number.isNaN(+a) || Number.isNaN(+b) || b <= a) return 0;
    return Math.max(1, Math.ceil((b - a) / 86400000));
  };

  const estimate = () => {
    const opt = unitSel.selectedOptions[0];
    const rate = Number(opt?.dataset.rate ?? 0);
    const d = days();
    if (!rate || !d) { totalEl.textContent = '—'; detailEl.textContent = d ? 'pilih unit' : 'periksa waktu mulai/kembali'; return; }
    totalEl.textContent = rupiah(d * rate);
    detailEl.textContent = `${d} hari × ${rupiah(rate)}`;
  };

  const refreshUnits = async () => {
    if (!days()) { estimate(); return; }
    const mine = ++seq;
    const q = new URLSearchParams({ start: form.elements.start.value, end: form.elements.end.value });
    try {
      const data = await api(`/api/availability?${q}`);
      if (mine !== seq) return;
      const keep = unitSel.value;
      unitSel.innerHTML = '<option value="">Pilih unit…</option>' + data.units.map((u) => {
        const why = u.available ? '' : ` — ${u.reason === 'perawatan' ? 'perawatan' : 'bentrok'}`;
        return `<option value="${u.id}" data-rate="${u.daily_rate}"${u.available ? '' : ' disabled'}${u.available && String(u.id) === keep ? ' selected' : ''}>${esc(`${u.plate} · ${u.model} · ${rupiah(u.daily_rate)}/hari${why}`)}</option>`;
      }).join('');
      hint.textContent = `${data.available} unit tersedia di rentang ini.`;
    } catch (err) {
      hint.textContent = err.message || 'Ketersediaan gagal dimuat.';
    }
    estimate();
  };

  form.elements.start.addEventListener('change', () => {
    // Geser waktu kembali agar durasi tetap ≥ 1 hari jika mulai melewati kembali.
    const a = new Date(form.elements.start.value);
    const b = new Date(form.elements.end.value);
    if (!Number.isNaN(+a) && (Number.isNaN(+b) || b <= a)) {
      const e = new Date(+a + 86400000);
      const pad = (n) => String(n).padStart(2, '0');
      form.elements.end.value = `${e.getFullYear()}-${pad(e.getMonth() + 1)}-${pad(e.getDate())}T${pad(e.getHours())}:${pad(e.getMinutes())}`;
    }
    refreshUnits();
  });
  form.elements.end.addEventListener('change', refreshUnits);
  unitSel.addEventListener('change', estimate);
  estimate();
}
