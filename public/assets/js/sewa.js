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

// Pengembalian operasional (non-GPS): pratinjau biaya keterlambatan, biaya tambahan manual, dan poin risiko.
const ret = document.getElementById('return-form');
if (ret) {
  const rupiah = (n) => `Rp ${Math.round(n).toLocaleString('id-ID')}`;
  const LABELS = {
    telat: 'Terlambat mengembalikan',
    telat_lama: 'Terlambat lebih dari 1 hari',
    bayar_kurang: 'Pembayaran belum lunas',
    kerusakan_unit: 'Kerusakan unit / kelengkapan hilang',
    pelanggaran_manual: 'Pelanggaran operasional (catatan petugas)',
  };
  const k = (name) => ret.querySelector(`[data-k="${name}"]`);
  const refresh = async () => {
    const q = new URLSearchParams({
      at: ret.elements.returned_at.value,
      payment: ret.elements.payment.value,
      extra_fee: ret.elements.extra_fee?.value || '0',
      return_condition: ret.elements.return_condition?.value || 'baik',
    });
    try {
      const p = await api(`${ret.dataset.preview}?${q}`);
      k('base').textContent = rupiah(p.base);
      k('late').textContent = rupiah(p.late);
      k('late_hours').textContent = p.late_hours > 0 ? `${p.late_hours} jam` : '';
      if (k('extra_fee')) k('extra_fee').textContent = rupiah(p.extra_fee ?? 0);
      k('total').textContent = rupiah(p.total);
      k('score').textContent = `${p.score_before} → ${p.score_after}`;
      k('risk').innerHTML = p.risk.map((e) => `<li><span class="num bad">+${e.points}</span><span>${esc(LABELS[e.kind] ?? e.kind)}</span></li>`).join('');
      k('suggest').hidden = !p.suggest_blacklist;
    } catch { /* validasi tampil saat simpan */ }
  };
  ret.elements.returned_at.addEventListener('change', refresh);
  ret.elements.payment.addEventListener('change', refresh);
  ret.elements.extra_fee?.addEventListener('input', refresh);
  ret.elements.return_condition?.addEventListener('change', refresh);
}
