// Peta Live: poll /api/live tiap 2 dtk (10 dtk saat tab tersembunyi), interpolasi posisi & heading dengan rAF.
import { api, toast } from './app.js';
import { createMap, stateColorClass } from './map.js';
import { createFleet, isProblem } from './fleet.js';
import { createDetail } from './detail.js';
import { createTicker } from './ticker.js';
import { extraActions, initShortcuts } from './live-actions.js';

const boot = JSON.parse(document.getElementById('boot').textContent);
const cfg = boot.config;
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const TRAIL_MS = 60_000;

const units = new Map(); // id → { data, from, to, t0, dur, disp, trail }
let since = 0;
let selected = null;
let lastPoll = performance.now();

const statusEl = document.querySelector('[data-map-status]');
const mapApi = createMap(document.querySelector('[data-map]'), boot);
const fleet = createFleet(document.querySelector('[data-rail]'), (id, fly) => select(id, fly));
const detail = createDetail(document.querySelector('[data-detail]'), {
  config: cfg,
  onClose: () => select(null),
  actions: extraActions({ config: cfg, getUnit: (id) => units.get(id)?.data, map: mapApi }),
});
const ticker = createTicker(document.querySelector('[data-ticker]'), {
  onView: (a) => select(a.unit_id, true),
  onNew: (a) => { mapApi.alerting(a.unit_id); if (a.severity === 'kritis') toast(a.message, 'danger'); },
});
mapApi.onMarkerClick((id) => select(id, false));
initShortcuts({ getSelected: () => selected, config: cfg });

// Tutup/buka rail
const railBtn = document.querySelector('[data-rail-toggle]');
railBtn.addEventListener('click', () => {
  const live = document.querySelector('.live');
  const closed = live.classList.toggle('is-rail-closed');
  railBtn.setAttribute('aria-expanded', String(!closed));
  railBtn.querySelector('use').setAttribute('href', closed ? '#i-layout-sidebar-left-expand' : '#i-layout-sidebar-left-collapse');
  setTimeout(() => mapApi.invalidate(), 50);
});

function select(id, fly = false) {
  selected = id;
  fleet.select(id);
  for (const [uid, s] of units) mapApi.style(s.data, uid === id);
  const s = id != null ? units.get(id) : null;
  if (!s) { detail.hide(); return; }
  detail.show(s.data);
  if (fly && s.disp) mapApi.flyTo(s.disp.lat, s.disp.lng, !document.querySelector('[data-detail]').hidden);
}

function apply(payload) {
  const now = performance.now();
  const dur = Math.min(Math.max(now - lastPoll, 500), 12_000);
  lastPoll = now;
  for (const u of payload.units) {
    let s = units.get(u.id);
    const prevState = s?.data.live_state;
    if (!s) { s = { data: u, trail: [] }; units.set(u.id, s); }
    s.data = { ...s.data, ...u };
    if (u.lat != null) {
      const target = { lat: u.lat, lng: u.lng, heading: u.heading ?? 0 };
      if (!s.disp || reduced) { s.disp = { ...target }; s.from = s.to = target; s.t0 = 0; }
      else { s.from = { ...s.disp }; s.to = target; s.t0 = now; s.dur = dur; }
      if (u.live_state !== 'parkir') s.trail.push({ lat: u.lat, lng: u.lng, t: Date.now() });
    }
    mapApi.style(s.data, s.data.id === selected);
    if (s.disp) mapApi.move(u.id, s.disp.lat, s.disp.lng, s.disp.heading);
    detail.update(s.data);
    if (prevState && prevState !== u.live_state && isProblem(u)) mapApi.alerting(u.id);
  }
  const cut = Date.now() - TRAIL_MS;
  for (const [id, s] of units) {
    s.trail = s.trail.filter((p) => p.t >= cut);
    // Titik terbaru = target interpolasi; jejak berhenti di titik awal leg agar tidak mendahului marker.
    mapApi.trail(id, reduced ? s.trail : s.trail.slice(0, -1), `--st-${{ ok: 'ok', move: 'move', warn: 'warn', danger: 'danger', critical: 'critical', off: 'off' }[stateColorClass(s.data)]}`);
  }
  const all = [...units.values()].map((s) => s.data);
  fleet.update(all);
  ticker.update(payload.alerts);
  updateSummary(all);
}

function updateSummary(all) {
  const set = (k, v) => { const el = document.querySelector(`[data-sum="${k}"]`); if (el) el.textContent = v; };
  set('tersedia', all.filter((u) => u.status === 'tersedia').length);
  set('disewa', all.filter((u) => u.status === 'disewa').length);
  const bad = all.filter(isProblem).length;
  set('bermasalah', bad);
  document.querySelector('[data-sum-wrap="bermasalah"]')?.classList.toggle('is-bad', bad > 0);
}

const lerpAngle = (a, b, k) => { const d = ((((b - a) % 360) + 540) % 360) - 180; return (a + d * k + 360) % 360; };
function frame(t) {
  for (const [id, s] of units) {
    if (!s.t0 || !s.to) continue;
    const k = Math.min(1, (t - s.t0) / s.dur);
    s.disp = {
      lat: s.from.lat + (s.to.lat - s.from.lat) * k,
      lng: s.from.lng + (s.to.lng - s.from.lng) * k,
      heading: lerpAngle(s.from.heading, s.to.heading, Math.min(1, k * 2)),
    };
    mapApi.move(id, s.disp.lat, s.disp.lng, s.disp.heading);
    if (k >= 1) s.t0 = 0;
  }
  requestAnimationFrame(frame);
}
if (!reduced) requestAnimationFrame(frame);

// Unit terpilih via URL (#unit-3) — dipakai dari halaman lain; dipilih setelah data pertama tiba.
const hashSel = location.hash.match(/^#unit-(\d+)$/);
let pendingSelect = hashSel ? Number(hashSel[1]) : null;
window.addEventListener('hashchange', () => {
  const h = location.hash.match(/^#unit-(\d+)$/);
  if (!h) return;
  if (units.has(Number(h[1]))) select(Number(h[1]), true); else pendingSelect = Number(h[1]);
});

// Mode presentasi: sekali di awal, zoom ke kumpulan motor agar plat terbaca dari belakang kelas.
let fitted = false;
function fitUnits() {
  const all = [...units.values()].map((s) => s.data).filter((d) => d.lat != null);
  const rented = all.filter((d) => d.rental_id);
  const pts = (rented.length >= 2 ? rented : all).map((d) => [d.lat, d.lng]);
  if (pts.length === 0) return false;
  // Ruang bawah untuk ticker alert yang melayang.
  // Tunda sampai layout & animasi fit zona awal selesai; Leaflet mengabaikan zoom baru di tengah animasi.
  setTimeout(() => {
    mapApi.map.invalidateSize();
    mapApi.map.fitBounds(pts, { paddingTopLeft: [60, 60], paddingBottomRight: [60, 240], maxZoom: 15 });
  }, 600);
  return true;
}

let failures = 0;
async function poll() {
  try {
    const data = await api(`/api/live?since=${since}`);
    since = data.now;
    apply(data);
    if (!fitted && document.body.classList.contains('is-present')) fitted = fitUnits();
    if (pendingSelect !== null && units.has(pendingSelect)) { select(pendingSelect, true); pendingSelect = null; }
    failures = 0;
    statusEl.hidden = units.size > 0 && [...units.values()].some((s) => s.disp);
    if (!statusEl.hidden) statusEl.textContent = 'Menunggu sinyal pertama…';
    statusEl.classList.remove('is-error');
  } catch (e) {
    failures += 1;
    if (failures >= 2) {
      statusEl.hidden = false; statusEl.classList.add('is-error');
      statusEl.textContent = 'Koneksi ke server terputus. Mencoba lagi…';
    }
  }
  setTimeout(poll, document.hidden ? cfg.hiddenPollMs : cfg.pollMs);
}
document.addEventListener('visibilitychange', () => { if (!document.hidden) lastPoll = performance.now(); });
poll();

