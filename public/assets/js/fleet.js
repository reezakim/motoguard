// Rail armada kiri: baris padat, filter status, cari plat/penyewa; klik → pilih unit.
import { esc, pill } from './app.js';

const PROBLEM = ['luar_zona', 'ngebut', 'sinyal_hilang', 'mesin_mati_paksa', 'telat'];
export const isProblem = (u) => PROBLEM.includes(u.live_state);
const isMoving = (u) => !isProblem(u) && u.live_state === 'bergerak';
const isParked = (u) => !isProblem(u) && (u.live_state ?? 'parkir') === 'parkir';

export function createFleet(root, onSelect) {
  const list = root.querySelector('[data-fleet]');
  const empty = root.querySelector('[data-fleet-empty]');
  const search = root.querySelector('[data-fleet-search]');
  let filter = 'semua';
  let query = '';
  let selected = null;
  let units = [];

  root.querySelector('[data-fleet-filter]').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-f]');
    if (!b) return;
    filter = b.dataset.f;
    root.querySelectorAll('[data-f]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    render();
  });
  search.addEventListener('input', () => { query = search.value.trim().toLowerCase(); render(); });
  list.addEventListener('click', (ev) => {
    const row = ev.target.closest('[data-id]');
    if (row) onSelect(Number(row.dataset.id), true);
  });
  list.addEventListener('keydown', (ev) => {
    const row = ev.target.closest('[data-id]');
    if (!row) return;
    if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); onSelect(Number(row.dataset.id), true); }
    if (ev.key === 'ArrowDown') { ev.preventDefault(); row.nextElementSibling?.focus(); }
    if (ev.key === 'ArrowUp') { ev.preventDefault(); row.previousElementSibling?.focus(); }
  });

  const match = (u) => {
    if (filter === 'bergerak' && !isMoving(u)) return false;
    if (filter === 'parkir' && !isParked(u)) return false;
    if (filter === 'masalah' && !isProblem(u)) return false;
    if (!query) return true;
    return [u.plate, u.code, u.model, u.renter_name].some((v) => String(v ?? '').toLowerCase().includes(query));
  };

  function rowHtml(u) {
    const state = u.status === 'perawatan' || u.status === 'nonaktif' ? u.status : (u.live_state ?? 'parkir');
    const who = u.renter_name ? esc(u.renter_name) : (u.status === 'tersedia' ? 'Tersedia di garasi' : esc(u.status));
    return `<span class="plate">${esc(u.plate)}</span>
      <span class="fleet__model">${esc(u.model)}</span>
      <span class="fleet__speed">${u.speed_kmh ?? 0} <small>km/j</small></span>
      <span class="fleet__meta">${who}</span>${pill(state)}`;
  }

  function render() {
    const counts = { semua: units.length, bergerak: units.filter(isMoving).length, parkir: units.filter(isParked).length, masalah: units.filter(isProblem).length };
    for (const [k, v] of Object.entries(counts)) root.querySelector(`[data-fc="${k}"]`).textContent = v;
    const shown = units.filter(match).sort((a, b) => (isProblem(b) - isProblem(a)) || a.code.localeCompare(b.code));
    const existing = new Map([...list.querySelectorAll('[data-id]')].map((li) => [Number(li.dataset.id), li]));
    list.querySelectorAll('.is-skeleton').forEach((n) => n.remove());
    shown.forEach((u, i) => {
      let li = existing.get(u.id);
      const html = rowHtml(u);
      if (!li) {
        li = document.createElement('li');
        li.className = 'fleet__row'; li.dataset.id = u.id; li.tabIndex = 0; li.setAttribute('role', 'option');
      }
      if (li._html !== html) { li.innerHTML = html; li._html = html; }
      li.setAttribute('aria-selected', String(u.id === selected));
      if (list.children[i] !== li) list.insertBefore(li, list.children[i] ?? null);
      existing.delete(u.id);
    });
    existing.forEach((li) => li.remove());
    empty.hidden = shown.length > 0;
  }

  return {
    update(all) { units = all; render(); },
    select(id) {
      selected = id; render();
      list.querySelector(`[data-id="${id}"]`)?.scrollIntoView({ block: 'nearest' });
    },
  };
}
