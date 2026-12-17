// Form sewa: unit tersedia mengikuti rentang (GET /api/availability) + estimasi biaya dasar.
import { api, esc, showRetry } from './app.js';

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
    if (!rate || !d) { totalEl.textContent = '-'; detailEl.textContent = d ? 'pilih unit' : 'periksa waktu mulai/kembali'; return; }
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
        const why = u.available ? '' : `, ${u.reason === 'perawatan' ? 'perawatan' : 'bentrok'}`;
        return `<option value="${u.id}" data-rate="${u.daily_rate}"${u.available ? '' : ' disabled'}${u.available && String(u.id) === keep ? ' selected' : ''}>${esc(`${u.plate} · ${u.model} · ${rupiah(u.daily_rate)}/hari${why}`)}</option>`;
      }).join('');
      hint.textContent = `${data.available} unit tersedia di rentang ini.`;
    } catch (err) {
      showRetry(hint, err.message || 'Ketersediaan unit gagal dimuat.', refreshUnits);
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

// Langkah konfirmasi sebelum pengembalian dikunci: ringkasan dulu, baru kirim.
if (ret) {
  const dlg = document.querySelector('[data-return-confirm]');
  let confirmed = false;
  const text = (sel) => ret.querySelector(sel)?.selectedOptions?.[0]?.textContent.trim() ?? '';
  ret.addEventListener('submit', (ev) => {
    if (confirmed || !dlg?.showModal) return;
    // Berhenti di sini supaya penangan form umum di app.js tidak mengirim sebelum petugas yakin.
    ev.preventDefault();
    ev.stopPropagation();
    dlg.querySelector('[data-rc="condition"]').textContent = text('select[name="return_condition"]');
    dlg.querySelector('[data-rc="payment"]').textContent = text('select[name="payment"]');
    dlg.querySelector('[data-rc="total"]').textContent = ret.querySelector('[data-k="total"]').textContent;
    dlg.showModal();
    dlg.querySelector('[data-rc-yes]').focus();
  });
  dlg?.querySelector('[data-rc-no]').addEventListener('click', () => dlg.close());
  dlg?.querySelector('[data-rc-yes]').addEventListener('click', () => {
    confirmed = true;
    dlg.close();
    ret.requestSubmit(ret.querySelector('[data-return-submit]'));
    confirmed = false;
  });
}
