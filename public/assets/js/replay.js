// Replay rute: jejak berwarna per kecepatan, titik kejadian alert, slider waktu + play 1×/4×/16×.
import { api, esc, fmt, icon } from './app.js';

const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
const SPEED = [[40, '--st-move', '≤ 40', 'move'], [70, '--st-warn', '41–70', 'warn'], [Infinity, '--st-danger', '> 70', 'danger']];
const bucket = (kmh) => SPEED.findIndex(([max]) => kmh <= max);

/**
 * @param {L.Map} map
 * @param {HTMLElement} root   wadah kontrol
 * @param {{unitId:number, to?:string, mins?:number, focus?:number, fit?:boolean}} opt
 */
export function createReplay(map, root, opt) {
  const L = window.L;
  const layer = L.layerGroup().addTo(map);
  let data = null;
  let t = 0;
  let playing = false;
  let speed = 4;
  let last = 0;
  let marker = null;

  root.classList.add('replay');
  root.innerHTML = `
    <div class="replay__row">
      <button class="btn btn--icon" type="button" data-play title="Putar/jeda (spasi)">${icon('player-play')}<span class="sr-only">Putar</span></button>
      <input class="replay__slider" type="range" min="0" max="1000" value="0" step="1" aria-label="Waktu replay" data-slider>
      <span class="mono replay__time" data-time>—</span>
    </div>
    <div class="replay__row replay__opts">
      <div class="chips" role="group" aria-label="Kecepatan putar">
        ${[1, 4, 16].map((s) => `<button type="button" class="chip" data-speed="${s}" aria-pressed="${s === speed}">${s}×</button>`).join('')}
      </div>
      <label class="replay__range"><span class="muted">Rentang</span>
        <select class="select select--sm" data-mins>${[15, 30, 60, 120, 360].map((m) => `<option value="${m}"${m === (opt.mins ?? 30) ? ' selected' : ''}>${m < 60 ? `${m} mnt` : `${m / 60} jam`}</option>`).join('')}</select></label>
      <span class="replay__legend">${SPEED.map(([, , l, k]) => `<span><i class="sw sw--${k}"></i>${l} km/j</span>`).join('')}</span>
    </div>
    <p class="muted replay__msg" data-msg>Memuat jejak…</p>`;
  const slider = root.querySelector('[data-slider]');
  const timeEl = root.querySelector('[data-time]');
  const msg = root.querySelector('[data-msg]');
  const playBtn = root.querySelector('[data-play]');

  function setPlaying(p) {
    playing = p;
    playBtn.innerHTML = `${icon(p ? 'player-pause' : 'player-play')}<span class="sr-only">${p ? 'Jeda' : 'Putar'}</span>`;
    last = performance.now();
    if (p) requestAnimationFrame(step);
  }

  function posAt(time) {
    const pts = data.points;
    if (time <= pts[0][0]) return pts[0];
    for (let i = 1; i < pts.length; i++) {
      if (pts[i][0] >= time) {
        const a = pts[i - 1]; const b = pts[i];
        const k = (time - a[0]) / Math.max(1, b[0] - a[0]);
        return [time, a[1] + (b[1] - a[1]) * k, a[2] + (b[2] - a[2]) * k, k < 0.5 ? a[3] : b[3], b[4]];
      }
    }
    return pts[pts.length - 1];
  }

  function draw() {
    if (!data?.points.length) return;
    const p = posAt(t);
    marker.setLatLng([p[1], p[2]]);
    marker.setStyle({ color: css(SPEED[bucket(p[3])][1]) });
    const t0 = data.points[0][0]; const t1 = data.points[data.points.length - 1][0];
    slider.value = String(Math.round(((t - t0) / Math.max(1, t1 - t0)) * 1000));
    timeEl.textContent = `${fmt.time(new Date(t))} · ${p[3]} km/j`;
  }

  function step(now) {
    if (!playing) return;
    const dt = now - last; last = now;
    t += dt * speed;
    const end = data.points[data.points.length - 1][0];
    if (t >= end) { t = end; draw(); setPlaying(false); return; }
    draw();
    requestAnimationFrame(step);
  }

  async function load(mins) {
    setPlaying(false);
    layer.clearLayers();
    msg.hidden = false; msg.textContent = 'Memuat jejak…';
    const q = new URLSearchParams({ mins: String(mins) });
    if (opt.to) q.set('to', opt.to);
    try {
      data = await api(`/api/units/${opt.unitId}/track?${q}`);
    } catch (e) { msg.textContent = e.message || 'Jejak gagal dimuat.'; return; }
    const pts = data.points;
    if (pts.length < 2) { msg.textContent = 'Tidak ada posisi di rentang ini. Perbesar rentang waktu.'; return; }
    msg.hidden = true;
    // Jejak: segmen per kelompok kecepatan.
    let seg = [[pts[0][1], pts[0][2]]]; let b = bucket(pts[0][3]);
    const flush = () => { if (seg.length > 1) L.polyline(seg, { color: css(SPEED[b][1]), weight: 4, opacity: 0.85, interactive: false }).addTo(layer); };
    for (let i = 1; i < pts.length; i++) {
      seg.push([pts[i][1], pts[i][2]]);
      const nb = bucket(pts[i][3]);
      if (nb !== b) { flush(); seg = [[pts[i][1], pts[i][2]]]; b = nb; }
    }
    flush();
    // Titik kejadian.
    for (const e of data.events) {
      const at = e.lat != null ? [e.lat, e.lng] : (() => { const p = posAt(e.t); return [p[1], p[2]]; })();
      const sev = { kritis: '--st-critical', bahaya: '--st-danger', peringatan: '--st-warn' }[e.severity] ?? '--ink-2';
      L.circleMarker(at, { radius: 6, color: css('--surface'), weight: 2, fillColor: css(sev), fillOpacity: 1 })
        .bindTooltip(`<b>${esc(fmt.time(new Date(e.t)))}</b> ${esc(e.message)}`, { direction: 'top' })
        .on('click', () => { t = e.t; draw(); })
        .addTo(layer)
        .getElement()?.setAttribute('data-event', e.type);
    }
    marker = L.circleMarker([pts[0][1], pts[0][2]], { radius: 8, color: css('--st-move'), weight: 3, fillColor: css('--surface'), fillOpacity: 1 }).addTo(layer);
    const focus = opt.focus && opt.focus >= pts[0][0] ? opt.focus - 60_000 : pts[0][0];
    t = Math.min(focus, pts[pts.length - 1][0]);
    draw();
    map.invalidateSize();
    if (opt.fit !== false) map.fitBounds(L.latLngBounds(pts.map((p) => [p[1], p[2]])), { padding: [24, 24], maxZoom: 16 });
  }

  playBtn.addEventListener('click', () => {
    if (!data?.points.length) return;
    if (!playing && t >= data.points[data.points.length - 1][0]) t = data.points[0][0];
    setPlaying(!playing);
  });
  slider.addEventListener('input', () => {
    if (!data?.points.length) return;
    const t0 = data.points[0][0]; const t1 = data.points[data.points.length - 1][0];
    t = t0 + (Number(slider.value) / 1000) * (t1 - t0);
    draw();
  });
  root.querySelectorAll('[data-speed]').forEach((b) => b.addEventListener('click', () => {
    speed = Number(b.dataset.speed);
    root.querySelectorAll('[data-speed]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
  }));
  root.querySelector('[data-mins]').addEventListener('change', (ev) => load(Number(ev.target.value)));
  root.addEventListener('keydown', (ev) => { if (ev.key === ' ' && ev.target === slider) { ev.preventDefault(); playBtn.click(); } });

  load(opt.mins ?? 30);
  return { reload: load, get time() { return t; } };
}
