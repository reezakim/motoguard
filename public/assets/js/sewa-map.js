// Peta mini di detail sewa: posisi terakhir HP penyewa, atau rute hari ini (00:00 WIB sampai sekarang).
import { api, showRetry } from './app.js';

const el = document.querySelector('[data-minimap]');
if (el && window.L) {
  const L = window.L;
  const boot = JSON.parse(document.getElementById('boot').textContent);
  const note = document.querySelector('[data-map-note]');
  const tabs = document.querySelector('[data-map-tabs]');
  const css = (n) => getComputedStyle(document.documentElement).getPropertyValue(n).trim();
  const last = [Number(el.dataset.lat), Number(el.dataset.lng)];

  const map = L.map(el, { zoomControl: true, attributionControl: true }).setView(last, 16);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
  L.tileLayer(boot.config.tileUrl, {
    maxZoom: 19, subdomains: 'abcd',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  }).addTo(map);
  el.classList.toggle('is-osm', !boot.config.tileUrl.includes('cartocdn'));

  const dot = L.circleMarker(last, { radius: 9, weight: 3, color: css('--surface'), fillColor: css('--accent'), fillOpacity: 1 }).addTo(map);
  let route = null;
  let loaded = false;

  const say = (msg) => { note.textContent = msg; note.hidden = !msg; };

  async function showRoute() {
    if (!loaded) {
      say('Memuat rute…');
      try {
        const data = await api(`/api/units/${el.dataset.unit}/track?mins=${el.dataset.mins}`);
        const pts = data.points.map((p) => [p[1], p[2]]);
        loaded = true;
        if (pts.length >= 2) {
          route = L.polyline(pts, { color: css('--accent'), weight: 3, opacity: 0.8 }).addTo(map);
        } else {
          say('Belum ada rute hari ini. Posisi baru masuk setelah HP mulai mengirim.');
          return;
        }
      } catch (err) {
        showRetry(note, err.message || 'Rute gagal dimuat.', showRoute);
        return;
      }
    }
    if (route) {
      say(`${route.getLatLngs().length} titik sejak 00:00 WIB.`);
      map.fitBounds(route.getBounds(), { padding: [20, 20], maxZoom: 17 });
    }
  }

  tabs.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-view]');
    if (!b) return;
    tabs.querySelectorAll('[data-view]').forEach((x) => x.setAttribute('aria-selected', String(x === b)));
    if (b.dataset.view === 'route') {
      showRoute();
    } else {
      say('');
      map.setView(dot.getLatLng(), 16);
    }
  });
}
