// Peta opsional pilih titik rumah pada halaman /register (one-shot hanya saat tombol diklik atau klik peta manual).
import { toast } from './app.js';

const bootEl = document.getElementById('reg-boot');
const mapEl = document.getElementById('register-home-map');
if (bootEl && mapEl && window.L) {
  const boot = JSON.parse(bootEl.textContent);
  const L = window.L;
  const map = L.map(mapEl).setView([boot.branch.lat, boot.branch.lng], 12);
  L.tileLayer(boot.tileUrl, { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);

  const latEl = document.querySelector('[data-reg-home-lat]');
  const lngEl = document.querySelector('[data-reg-home-lng]');
  const srcEl = document.querySelector('[data-reg-home-source]');
  const accEl = document.querySelector('[data-reg-home-acc]');
  const sumEl = document.querySelector('[data-reg-home-summary]');
  const gpsBtn = document.querySelector('[data-reg-home-gps]');
  let marker = null;

  function setPin(lat, lng, source, accuracy = null) {
    const fLat = Number(lat).toFixed(6);
    const fLng = Number(lng).toFixed(6);
    latEl.value = fLat;
    lngEl.value = fLng;
    srcEl.value = source;
    accEl.value = accuracy !== null ? String(Math.round(accuracy)) : '';
    if (!marker) {
      marker = L.marker([Number(fLat), Number(fLng)], { draggable: true }).addTo(map);
      marker.on('dragend', () => {
        const p = marker.getLatLng();
        setPin(p.lat, p.lng, 'map_pin', null);
      });
    } else {
      marker.setLatLng([Number(fLat), Number(fLng)]);
    }
    sumEl.textContent = `Pin rumah: ${fLat}, ${fLng} (${source}${accuracy !== null ? `, ±${Math.round(accuracy)} m` : ''})`;
  }

  map.on('click', (ev) => setPin(ev.latlng.lat, ev.latlng.lng, 'map_pin', null));

  gpsBtn?.addEventListener('click', () => {
    if (!navigator.geolocation) {
      toast('Browser tidak mendukung geolokasi. Anda dapat klik peta manual atau cukup isi alamat teks.', 'warn');
      return;
    }
    gpsBtn.disabled = true;
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        gpsBtn.disabled = false;
        setPin(pos.coords.latitude, pos.coords.longitude, 'browser_gps_at_home', pos.coords.accuracy);
        map.setView([pos.coords.latitude, pos.coords.longitude], 16);
      },
      () => {
        gpsBtn.disabled = false;
        toast('Izin lokasi tidak tersedia/ditolak. Gunakan klik peta manual atau cukup isi alamat teks.', 'warn');
      },
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
    );
  });
}
