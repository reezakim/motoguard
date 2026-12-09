// Peta Leaflet: tile CARTO, poligon zona, marker SVG berstatus + panah heading, jejak memudar.
import { STATE } from './app.js';

const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const TRAIL_CHUNKS = [0.08, 0.18, 0.3, 0.45, 0.6];

const MARKER_SVG = `<svg viewBox="0 0 28 28" aria-hidden="true">
  <circle class="mk__pulse" cx="14" cy="14" r="12"/>
  <circle class="mk__halo" cx="14" cy="14" r="15.5"/>
  <circle class="mk__body" cx="14" cy="14" r="11"/>
  <circle class="mk__dot" cx="14" cy="14" r="4"/>
  <g class="mk__rot"><path class="mk__chev" d="M14 6.5 L19.5 18 L14 15.2 L8.5 18 Z"/></g>
</svg>`;

export function stateColorClass(u) {
  if (u.status === 'perawatan' || u.status === 'nonaktif') return 'off';
  const st = u.live_state ?? 'parkir';
  if (st === 'parkir') return u.status === 'disewa' ? 'off' : 'ok';
  return (STATE[st] ?? ['off'])[0];
}

export function createMap(el, boot, opts = {}) {
  const L = window.L;
  const night = document.documentElement.dataset.theme === 'night';
  const map = L.map(el, { zoomControl: true, attributionControl: true, preferCanvas: false })
    .setView(opts.center ?? boot.config.garage, opts.zoom ?? 13);
  map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');
  const carto = boot.config.tileUrl.includes('cartocdn');
  el.classList.toggle('is-osm', !carto);
  L.tileLayer(carto && night ? boot.config.tileUrl.replace('light_all', 'dark_all') : boot.config.tileUrl, {
    maxZoom: 19, subdomains: 'abcd',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
      + (carto ? ', &copy; <a href="https://carto.com/attributions">CARTO</a>' : '') + ', rute: OSRM',
  }).addTo(map);

  const zoneLayer = L.geoJSON(boot.zones.map((z) => ({ type: 'Feature', properties: z, geometry: z.geometry })), {
    style: (f) => ({
      color: f.properties.kind === 'terlarang' ? css('--st-danger') : css('--ink'),
      weight: 1.5, dashArray: '6 5', fillColor: css('--ink'), fillOpacity: 0.03, interactive: false,
    }),
  }).addTo(map);
  if (!opts.center && zoneLayer.getBounds().isValid()) map.fitBounds(zoneLayer.getBounds(), { padding: [20, 20] });

  const markers = new Map();
  const trails = new Map();
  let onClick = () => {};

  const syncLabels = () => el.classList.toggle('show-labels', map.getZoom() >= 15);
  map.on('zoomend', syncLabels); syncLabels();

  function ensure(u) {
    let m = markers.get(u.id);
    if (!m) {
      const icon = L.divIcon({ className: 'mk-icon', html: '', iconSize: [28, 28], iconAnchor: [14, 14] });
      m = L.marker([u.lat, u.lng], { icon, keyboard: true, title: u.plate, riseOnHover: true }).addTo(map);
      m.on('click', () => onClick(u.id));
      m.on('add', () => decorate(m, u));
      decorate(m, u);
      markers.set(u.id, m);
    }
    return m;
  }

  function decorate(m, u) {
    const host = m.getElement();
    if (!host || host.querySelector('.mk')) return;
    host.innerHTML = `<div class="mk">${MARKER_SVG}<span class="mk__label plate"></span></div>`;
    host.querySelector('.mk__label').textContent = u.plate;
    host.setAttribute('aria-label', `${u.plate} ${u.model}`);
  }

  return {
    map,
    onMarkerClick(fn) { onClick = fn; },
    /** Perbarui kelas status marker (dipanggil saat data unit berubah). */
    style(u, selected) {
      if (u.lat == null) return;
      const m = ensure(u);
      const mk = m.getElement()?.querySelector('.mk');
      if (!mk) return;
      const c = stateColorClass(u);
      mk.className = `mk mk--${c}` + ((u.live_state ?? 'parkir') === 'parkir' ? ' is-parked' : '')
        + (['danger', 'critical', 'warn'].includes(c) ? ' is-bad' : '') + (selected ? ' is-selected' : '')
        + (mk.classList.contains('is-alerting') ? ' is-alerting' : '');
      m.setZIndexOffset(selected ? 1000 : ['danger', 'critical'].includes(c) ? 500 : 0);
    },
    /** Posisi tampilan (hasil interpolasi), dipanggil tiap frame. */
    move(id, lat, lng, heading) {
      const m = markers.get(id);
      if (!m) return;
      m.setLatLng([lat, lng]);
      const rot = m.getElement()?.querySelector('.mk__rot');
      if (rot) rot.style.transform = `rotate(${heading}deg)`;
    },
    alerting(id) {
      const mk = markers.get(id)?.getElement()?.querySelector('.mk');
      if (!mk) return;
      mk.classList.remove('is-alerting'); void mk.offsetWidth; mk.classList.add('is-alerting');
      setTimeout(() => mk.classList.remove('is-alerting'), 2600);
    },
    /** Jejak 60 dtk: 5 potongan dengan opacity naik ke arah motor. */
    trail(id, points, colorVar) {
      let lines = trails.get(id);
      if (!lines) {
        lines = TRAIL_CHUNKS.map((op) => L.polyline([], { weight: 3, opacity: op, interactive: false, lineCap: 'round' }).addTo(map));
        trails.set(id, lines);
      }
      const color = css(colorVar);
      const n = points.length;
      lines.forEach((line, i) => {
        const a = Math.floor((i * (n - 1)) / lines.length);
        const b = Math.floor(((i + 1) * (n - 1)) / lines.length);
        line.setLatLngs(n > 1 ? points.slice(a, b + 1).map((p) => [p.lat, p.lng]) : []);
        line.setStyle({ color });
      });
    },
    /** Terbang ke unit; bila panel detail terbuka, titik digeser ke tengah area peta yang tidak tertutup. */
    flyTo(lat, lng, panelOpen = false) {
      const z = Math.max(map.getZoom(), 15);
      const shift = panelOpen && map.getSize().x > 900 ? 210 : 0;
      const target = map.unproject(map.project([lat, lng], z).add([shift, 0]), z);
      map.flyTo(target, z, { duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 0.6 });
    },
    invalidate() { map.invalidateSize(); },
  };
}
