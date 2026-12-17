// Dashboard: saring kartu armada lewat chip status dan pencarian plat/model/penyewa.
const root = document.querySelector('[data-fleet-section]');

// Armada kosong: chip dan pencarian tidak dirender.
if (root?.querySelector('[data-card-filter]')) {
  const cards = [...root.querySelectorAll('[data-card]')];
  const search = root.querySelector('[data-card-search]');
  const empty = root.querySelector('[data-card-empty]');
  let filter = 'semua';

  const render = () => {
    const q = search.value.trim().toLowerCase();
    let shown = 0;
    for (const c of cards) {
      const ok = (filter === 'semua' || c.dataset.state === filter) && c.textContent.toLowerCase().includes(q);
      c.hidden = !ok;
      if (ok) shown += 1;
    }
    empty.hidden = shown > 0;
  };

  root.querySelector('[data-card-filter]').addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-f]');
    if (!b) return;
    filter = b.dataset.f;
    root.querySelectorAll('[data-f]').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    render();
  });
  search.addEventListener('input', render);
}
