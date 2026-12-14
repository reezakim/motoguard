// Portal Penyewa: one-shot Geolocation (hanya getCurrentPosition saat diklik) + pin manual Leaflet.
import { api, toast } from './app.js';

const bootEl = document.getElementById('loc-boot');
if (bootEl && window.L) {
  const boot = JSON.parse(bootEl.textContent);
  const L = window.L;
  const center = [boot.branch.lat, boot.branch.lng];
  const tileUrl = boot.tileUrl;

  function initPicker(mapId, latEl, lngEl, srcEl, accEl, timeEl, summaryEl, gpsBtn, gpsSource) {
    const el = document.getElementById(mapId);
    if (!el) return;
    const map = L.map(el).setView(center, 13);
    L.tileLayer(tileUrl, { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);

    let marker = null;
    function setPoint(lat, lng, source, accuracy = null, capturedAt = new Date().toISOString()) {
      const fLat = Number(lat).toFixed(6);
      const fLng = Number(lng).toFixed(6);
      latEl.value = fLat;
      lngEl.value = fLng;
      srcEl.value = source;
      accEl.value = accuracy !== null ? String(Math.round(accuracy)) : '';
      timeEl.value = capturedAt;
      if (!marker) {
        marker = L.marker([Number(fLat), Number(fLng)], { draggable: true }).addTo(map);
        marker.on('dragend', () => {
          const p = marker.getLatLng();
          setPoint(p.lat, p.lng, 'map_pin', null);
        });
      } else {
        marker.setLatLng([Number(fLat), Number(fLng)]);
      }
      const accTxt = accuracy !== null ? ` · akurasi ±${Math.round(accuracy)} m` : '';
      summaryEl.textContent = `Titik terpilih: ${fLat}, ${fLng} · sumber: ${source}${accTxt} · ${capturedAt}`;
    }

    map.on('click', (ev) => {
      setPoint(ev.latlng.lat, ev.latlng.lng, 'map_pin', null);
    });

    if (gpsBtn) {
      gpsBtn.addEventListener('click', () => {
        if (!navigator.geolocation) {
          toast('Browser tidak mendukung geolokasi. Silakan klik peta untuk memilih pin manual.', 'warn');
          return;
        }
        gpsBtn.disabled = true;
        navigator.geolocation.getCurrentPosition(
          (pos) => {
            gpsBtn.disabled = false;
            const { latitude, longitude, accuracy } = pos.coords;
            setPoint(latitude, longitude, gpsSource, accuracy, new Date(pos.timestamp || Date.now()).toISOString());
            map.setView([latitude, longitude], 16);
            if (accuracy > 500) {
              toast(`Akurasi perangkat rendah (±${Math.round(accuracy)} m). Anda dapat menggeser pin secara manual agar lebih tepat.`, 'warn');
            }
          },
          (err) => {
            gpsBtn.disabled = false;
            const msg = {
              1: 'Izin lokasi ditolak. Silakan pilih titik secara manual pada peta.',
              2: 'Lokasi perangkat tidak tersedia. Silakan pilih titik secara manual pada peta.',
              3: 'Waktu permintaan lokasi habis. Coba lagi atau pilih pin manual pada peta.',
            }[err.code] || 'Gagal memperoleh lokasi perangkat. Gunakan pin manual.';
            toast(msg, 'warn');
          },
          { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 },
        );
      });
    }
  }

  const regForm = document.querySelector('[data-reg-location]');
  if (regForm) {
    initPicker(
      'reg-map',
      regForm.querySelector('[data-reg-lat]'),
      regForm.querySelector('[data-reg-lng]'),
      regForm.querySelector('[data-reg-source]'),
      regForm.querySelector('[data-reg-acc]'),
      regForm.querySelector('[data-reg-time]'),
      regForm.querySelector('[data-reg-summary]'),
      regForm.querySelector('[data-reg-gps]'),
      'browser_gps',
    );
    regForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const body = Object.fromEntries(new FormData(regForm).entries());
      try {
        await api('/api/customer/locations/registration', { method: 'POST', body });
        toast('Lokasi pendaftaran berhasil disimpan');
        window.location.reload();
      } catch (e) {
        toast(e.message || 'Gagal menyimpan lokasi pendaftaran', 'danger');
      }
    });
  }

  const homeForm = document.querySelector('[data-home-location]');
  if (homeForm) {
    initPicker(
      'home-map',
      homeForm.querySelector('[data-home-lat]'),
      homeForm.querySelector('[data-home-lng]'),
      homeForm.querySelector('[data-home-source]'),
      homeForm.querySelector('[data-home-acc]'),
      homeForm.querySelector('[data-home-time]'),
      homeForm.querySelector('[data-home-summary]'),
      homeForm.querySelector('[data-home-gps]'),
      'browser_gps_at_home',
    );
    homeForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const body = Object.fromEntries(new FormData(homeForm).entries());
      try {
        await api('/api/customer/locations/home', { method: 'POST', body });
        toast('Titik rumah berhasil disimpan');
        window.location.reload();
      } catch (e) {
        toast(e.message || 'Gagal menyimpan titik rumah', 'danger');
      }
    });
  }
}
