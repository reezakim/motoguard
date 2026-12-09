// Detail insiden: peta mini posisi kejadian + log "WA dikirim".
import { api, toast } from './app.js';
import { createMap } from './map.js';

const el = document.getElementById('incident-map');
if (el && window.L) {
  const boot = JSON.parse(document.getElementById('boot').textContent);
  const lat = Number(el.dataset.lat);
  const lng = Number(el.dataset.lng);
  const m = createMap(el, boot, { center: [lat, lng], zoom: 14 });
  window.L.circleMarker([lat, lng], { radius: 7, color: getComputedStyle(document.documentElement).getPropertyValue('--st-danger').trim(), weight: 3, fillOpacity: 0.2 }).addTo(m.map);
}

document.addEventListener('click', (ev) => {
  const a = ev.target.closest('a[data-wa]');
  if (!a) return;
  api(`/api/alerts/${a.dataset.wa}/log`, { method: 'POST', body: { action: 'wa' } })
    .then(() => toast('Tindakan WA dicatat'))
    .catch(() => {});
});
