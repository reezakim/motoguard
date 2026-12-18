// Peta Lokasi Penyewa (Admin): cabang rental, lokasi pendaftaran (biru), titik rumah (hijau), dan posisi
// terakhir HP penyewa (cincin) untuk sewa aktif yang dilacak. Koordinat tidak disimpan di localStorage/sessionStorage.
import { api, esc, showRetry } from './app.js';

const bootEl = document.getElementById('loc-boot');
const mapEl = document.querySelector('[data-loc-map]');
if (bootEl && mapEl && window.L) {
  const boot = JSON.parse(bootEl.textContent);
  const L = window.L;
  const map = L.map(mapEl).setView([boot.branch.lat, boot.branch.lng], 12);
  L.tileLayer(boot.tileUrl, { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);

  const layer = L.layerGroup().addTo(map);
  const listEl = document.querySelector('[data-loc-list]');
  const emptyEl = document.querySelector('[data-loc-empty]');
  const loadingEl = document.querySelector('[data-loc-loading]');
  const detailEl = document.querySelector('[data-loc-detail]');
  const searchEl = document.querySelector('[data-loc-search]');

  let statusFilter = 'semua';
  let typeFilter = 'semua';
  let query = '';
  let points = [];

  const SOURCE_LABEL = {
    browser_gps: 'Browser GPS (pendaftaran)',
    browser_gps_at_home: 'Browser GPS (pernyataan di rumah)',
    map_pin: 'Pin manual penyewa',
    admin_pin: 'Koreksi petugas',
  };

  function pinIcon(mod) {
    return L.divIcon({
      className: 'loc-pin',
      html: `<span class="pin ${mod}"></span>`,
      iconSize: [16, 16],
      iconAnchor: [8, 8],
    });
  }

  function formatAddress(addr) {
    if (!addr || typeof addr !== 'object') return '-';
    return [addr.street, addr.rt_rw, addr.kelurahan, addr.kecamatan, addr.city, addr.province, addr.postal_code]
      .filter(Boolean)
      .join(', ') || '-';
  }

  function showDetail(p) {
    if (!detailEl) return;
    const kindLabel = p.location_type === 'home' ? 'Titik rumah (diisi/dipilih penyewa)' : 'Lokasi pendaftaran';
    const rel = p.active_rental
      ? `<p class="notice notice--info">Relasi transaksi: Motor <b>${esc(p.active_rental.model)} (${esc(p.active_rental.plate)})</b> sedang disewa oleh ${esc(p.renter_name)} (${esc(p.active_rental.code)}). <i>Ini bukan lokasi kendaraan saat ini.</i></p>`
      : '<p class="muted">Tidak ada transaksi sewa aktif.</p>';
    detailEl.innerHTML = `
      <div class="panel__head">
        <h2>${esc(p.renter_code)} · ${esc(p.renter_name)}</h2>
        <button type="button" class="btn btn--text btn--sm" data-close-detail>Tutup</button>
      </div>
      <div class="panel__body">
        <dl class="dl">
          <dt>Kategori titik</dt><dd>${esc(kindLabel)}</dd>
          <dt>Sumber data</dt><dd>${esc(SOURCE_LABEL[p.source] || p.source)}</dd>
          <dt>Waktu tercatat (UTC)</dt><dd class="mono">${esc(p.received_at)}</dd>
          <dt>Akurasi</dt><dd class="mono">${p.accuracy_m !== null ? `±${esc(String(p.accuracy_m))} m` : '-'}</dd>
          <dt>Status alamat</dt><dd><b>${esc(p.verification_status === 'reviewed' ? 'Diperiksa petugas' : 'Belum diverifikasi petugas')}</b></dd>
          ${p.location_type === 'home' ? `<dt>Alamat domisili</dt><dd>${esc(formatAddress(p.address))}</dd>` : ''}
        </dl>
        ${rel}
      </div>`;
    detailEl.hidden = false;
    detailEl.querySelector('[data-close-detail]')?.addEventListener('click', () => { detailEl.hidden = true; });
  }

  function showPhone(h) {
    if (!detailEl) return;
    detailEl.innerHTML = `
      <div class="panel__head">
        <h2>${esc(h.renter_code)} · ${esc(h.renter_name)}</h2>
        <button type="button" class="btn btn--text btn--sm" data-close-detail>Tutup</button>
      </div>
      <div class="panel__body">
        <dl class="dl">
          <dt>Kategori titik</dt><dd>Posisi terakhir HP penyewa</dd>
          <dt>Sewa</dt><dd><span class="mono">${esc(h.rental_code)}</span> · <span class="plate">${esc(h.plate)}</span> ${esc(h.model)}</dd>
          <dt>Diterima</dt><dd class="mono">${h.recorded_at ? `${esc(h.recorded_at)} WIB` : 'Belum ada posisi'}</dd>
          <dt>Baterai HP</dt><dd class="mono">${h.battery !== null ? `${esc(String(h.battery))}%` : '-'}</dd>
          <dt>Jadwal kembali</dt><dd class="mono">${esc(h.end_at)} WIB</dd>
        </dl>
        ${h.signal_lost ? '<p class="notice notice--warn">HP sedang tidak mengirim sinyal. Ini posisi terakhir yang diketahui.</p>' : ''}
        <p class="muted">Yang terlacak HP penyewa, bukan motornya.</p>
        <a class="btn" href="/sewa?id=${Number(h.rental_id)}">Buka detail sewa</a>
      </div>`;
    detailEl.hidden = false;
    detailEl.querySelector('[data-close-detail]')?.addEventListener('click', () => { detailEl.hidden = true; });
  }

  function render(data) {
    layer.clearLayers();
    points = data.points || [];
    const phones = data.phones || [];

    // 1. Pin cabang rental
    const b = data.branch || boot.branch;
    L.marker([b.lat, b.lng], { icon: pinIcon('pin--base') })
      .bindPopup(`<b>${esc(b.name)}</b><br>${esc(b.address)}<br><small>Cabang rental</small>`)
      .addTo(layer);

    listEl.innerHTML = '';
    emptyEl.hidden = points.length + phones.length > 0;

    for (const h of phones) {
      const li = document.createElement('li');
      li.className = 'fleet__row';
      li.innerHTML = `
        <button type="button" class="btn btn--text loc-row">
          <span><b>${esc(h.renter_code)}</b> ${esc(h.renter_name)} <span class="muted">· ${h.recorded_at ? esc(h.recorded_at) : 'belum ada posisi'}</span></span>
          <span class="pill pill--${h.signal_lost ? 'warn' : 'move'}">${h.signal_lost ? 'HP senyap' : 'HP'}</span>
        </button>`;
      if (h.lat !== null && h.lng !== null) {
        const marker = L.marker([h.lat, h.lng], { icon: pinIcon('pin--phone') }).addTo(layer);
        marker.on('click', () => showPhone(h));
      }
      li.querySelector('button').addEventListener('click', () => {
        if (h.lat !== null && h.lng !== null) map.setView([h.lat, h.lng], 16);
        showPhone(h);
      });
      listEl.appendChild(li);
    }

    for (const p of points) {
      if (p.lat === null || p.lng === null) continue;
      const mod = p.location_type === 'home' ? 'pin--home' : '';
      const marker = L.marker([p.lat, p.lng], { icon: pinIcon(mod) }).addTo(layer);
      marker.on('click', () => showDetail(p));

      const li = document.createElement('li');
      li.className = 'fleet__row';
      li.innerHTML = `
        <button type="button" class="btn btn--text loc-row">
          <span><b>${esc(p.renter_code)}</b> ${esc(p.renter_name)}</span>
          <span class="pill pill--${p.location_type === 'home' ? 'ok' : 'move'}">${p.location_type === 'home' ? 'Rumah' : 'Daftar'}</span>
        </button>`;
      li.querySelector('button').addEventListener('click', () => {
        map.setView([p.lat, p.lng], 15);
        showDetail(p);
      });
      listEl.appendChild(li);
    }
  }

  async function load() {
    const qs = new URLSearchParams({ status: statusFilter, type: typeFilter, q: query });
    try {
      const data = await api(`/api/admin/locations?${qs.toString()}`);
      if (loadingEl) loadingEl.hidden = true;
      render(data);
    } catch (e) {
      if (loadingEl) {
        loadingEl.classList.remove('is-loading');
        showRetry(loadingEl, `${e.message || 'Lokasi penyewa gagal dimuat.'}`, () => { loadingEl.classList.add('is-loading'); loadingEl.textContent = 'Memuat lokasi penyewa...'; load(); });
      }
    }
  }

  document.querySelector('[data-loc-status]')?.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-status]');
    if (!b) return;
    statusFilter = b.dataset.status;
    document.querySelectorAll('[data-status]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    load();
  });

  document.querySelector('[data-loc-type]')?.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-type]');
    if (!b) return;
    typeFilter = b.dataset.type;
    document.querySelectorAll('[data-type]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    load();
  });

  searchEl?.addEventListener('input', () => {
    query = searchEl.value.trim();
    load();
  });

  load();
}
