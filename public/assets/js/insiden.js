// Detail insiden: peta mini posisi kejadian + log "WA dikirim".
import { api, toast } from './app.js';
import { createMap } from './map.js';
import { createReplay } from './replay.js';

const el = document.getElementById('incident-map');
if (el && window.L) {
  const boot = JSON.parse(document.getElementById('boot').textContent);
  const lat = Number(el.dataset.lat);
  const lng = Number(el.dataset.lng);
  const m = createMap(el, boot, { center: [lat, lng], zoom: 14 });
  // Replay 30 mnt sekitar kejadian (20 mnt sebelum, 10 mnt sesudah).
  const at = Date.parse(`${el.dataset.at.replace(' ', 'T').slice(0, 19)}Z`);
  const to = new Date(Math.min(at + 10 * 60_000, Date.now())).toISOString().slice(0, 19) + 'Z';
  const slot = document.querySelector('[data-replay]');
  if (slot) createReplay(m.map, slot, { unitId: Number(el.dataset.unit), to, mins: 30, focus: at, fit: false });
}

document.addEventListener('click', (ev) => {
  const a = ev.target.closest('a[data-wa]');
  if (!a) return;
  api(`/api/alerts/${a.dataset.wa}/log`, { method: 'POST', body: { action: 'wa' } })
    .then(() => toast('Tindakan WA dicatat'))
    .catch(() => {});
});
