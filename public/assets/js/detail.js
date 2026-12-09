// Panel detail unit kanan: status, kecepatan, baterai, sinyal terakhir, zona + biaya R4 berjalan, sewa + sisa waktu.
import { esc, fmt, icon, parseUtc, pill } from './app.js';

/** R4: ceil(menit/15) × 0,25 × tarif per jam (sama dengan Domain/Fees). */
export const zoneFee = (minutes, perHour) => (minutes <= 0 ? 0 : Math.ceil(minutes / 15) * 0.25 * perHour);

export function createDetail(root, { config, onClose, actions = [] }) {
  let unit = null;

  root.addEventListener('click', (ev) => {
    if (ev.target.closest('[data-close]')) { onClose(); return; }
    const b = ev.target.closest('[data-action-key]');
    if (b && unit) actions.find((a) => a.key === b.dataset.actionKey)?.run(unit, b);
  });
  root.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') onClose(); });

  let slotUnit = null;

  function render() {
    if (!unit) { root.hidden = true; root.innerHTML = ''; slotUnit = null; return; }
    // Slot tindakan (konfirmasi matikan mesin, status perintah) bertahan saat data live masuk.
    const prevSlot = slotUnit === unit.id ? root.querySelector('[data-action-slot]') : null;
    const focused = prevSlot?.contains(document.activeElement) ? document.activeElement : null;
    const caret = focused && 'selectionStart' in focused ? [focused.selectionStart, focused.selectionEnd] : null;
    const u = unit;
    const state = u.status === 'perawatan' || u.status === 'nonaktif' ? u.status : (u.live_state ?? 'parkir');
    const outSince = parseUtc(u.out_since);
    const rentalEnd = parseUtc(u.rental_end_at);
    const acts = actions.filter((a) => a.visible(u));
    root.innerHTML = `
      <header class="detail__head">
        <span class="plate">${esc(u.plate)}</span>
        <div><div>${esc(u.model)}</div><div class="muted">${esc(u.code)} · ${esc(u.device_id ?? 'tanpa perangkat')}</div></div>
        <button class="btn btn--icon btn--text close" type="button" data-close title="Tutup (Esc)">${icon('x')}<span class="sr-only">Tutup</span></button>
      </header>
      <section class="detail__sec">
        <div>${pill(state)}</div>
        <div class="metrics">
          <div class="metric"><b>${u.speed_kmh ?? 0} <small>km/j</small></b><span>Kecepatan</span></div>
          <div class="metric"><b>${u.battery ?? '—'}${u.battery != null ? ' <small>%</small>' : ''}</b><span>Baterai alat</span></div>
          <div class="metric"><b data-ago="${esc(u.recorded_at ?? '')}">—</b><span>Sinyal terakhir</span></div>
        </div>
      </section>
      <section class="detail__sec">
        <h3>Zona</h3>
        ${u.in_zone === false && outSince
          ? `<p>${pill('luar_zona')} sejak <span class="mono">${fmt.time(outSince)}</span> WIB · <span data-out-dur></span></p>`
          : `<p>${icon('shield-check')} Di dalam zona kesepakatan</p>`}
        ${u.rental_code && ((u.in_zone === false && outSince) || u.rental_zone_minutes > 0)
          ? `<div><div class="fee-live" data-fee>${fmt.rp(zoneFee(u.rental_zone_minutes ?? 0, config.feePerHour))}</div>
             <div class="muted">Biaya luar zona transaksi ini · <span data-zone-min></span> (R4: ${fmt.rp(config.feePerHour)}/jam, per 15 mnt)</div></div>`
          : ''}
      </section>
      <section class="detail__sec">
        <h3>Sewa</h3>
        ${u.rental_code ? `<dl class="dl">
            <dt>Transaksi</dt><dd class="mono">${esc(u.rental_code)}</dd>
            <dt>Penyewa</dt><dd>${esc(u.renter_name)} <span class="muted mono">${esc(u.renter_phone ?? '')}</span></dd>
            <dt>Periode</dt><dd>${fmt.dateTime(parseUtc(u.rental_start_at))} – ${fmt.dateTime(rentalEnd)}</dd>
            <dt>Sisa waktu</dt><dd data-remaining>—</dd>
          </dl>` : `<p class="muted">Tidak sedang disewa.</p>`}
      </section>
      ${acts.length ? `<section class="detail__sec"><h3>Tindakan</h3><div class="btn-row">${acts.map((a) => a.button(u)).join('')}</div><div data-action-slot></div></section>` : ''}`;
    root.hidden = false;
    const slot = root.querySelector('[data-action-slot]');
    if (prevSlot && slot && prevSlot.childElementCount) slot.replaceWith(prevSlot);
    if (focused) { focused.focus({ preventScroll: true }); if (caret) try { focused.setSelectionRange(...caret); } catch { /* */ } }
    slotUnit = unit.id;
    tick();
  }

  function tick() {
    if (!unit) return;
    const now = Date.now();
    const ago = root.querySelector('[data-ago]');
    const rec = parseUtc(unit.recorded_at);
    if (ago) ago.textContent = rec ? fmt.ago(now - rec.getTime()) : 'belum ada';
    const out = parseUtc(unit.out_since);
    const current = out && unit.in_zone === false ? (now - out.getTime()) / 60000 : 0;
    const dur = root.querySelector('[data-out-dur]');
    if (dur && out) dur.textContent = fmt.duration(now - out.getTime());
    // R4 berjalan = episode selesai + episode sekarang, dibulatkan per 15 mnt atas total.
    const total = (unit.rental_zone_minutes ?? 0) + current;
    const fee = root.querySelector('[data-fee]');
    if (fee) fee.textContent = fmt.rp(zoneFee(total, config.feePerHour));
    const zm = root.querySelector('[data-zone-min]');
    if (zm) zm.textContent = `${Math.ceil(total)} mnt`;
    const rem = root.querySelector('[data-remaining]');
    const end = parseUtc(unit.rental_end_at);
    if (rem && end) {
      const left = end.getTime() - now;
      rem.textContent = fmt.duration(left);
      rem.className = left < 0 ? 'bad' : '';
    }
  }
  setInterval(tick, 1000);

  return {
    show(u) { const changed = unit?.id !== u?.id; unit = u; render(); if (changed) root.querySelector('[data-close]')?.focus({ preventScroll: true }); },
    update(u) { if (unit && u.id === unit.id) { unit = u; render(); } },
    hide() { unit = null; render(); },
    get unit() { return unit; },
  };
}
