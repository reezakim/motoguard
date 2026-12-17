// Dashboard: pencarian kartu armada langsung saat mengetik. Saringan status dan pencarian ada di URL
// (?f=disewa&q=vario), jadi tautan bisa dibagikan dan halaman tetap benar tanpa JS (Enter mengirim form).
const root = document.querySelector('[data-fleet-section]');
const form = root?.querySelector('[data-card-form]');

if (form) {
  const search = form.querySelector('[data-card-search]');
  const cards = [...root.querySelectorAll('[data-card]')];
  const chips = [...root.querySelectorAll('[data-f]')];
  const note = document.createElement('p');
  note.className = 'panel empty';
  note.hidden = true;
  note.textContent = 'Tidak ada motor yang cocok dengan pencarian ini.';
  root.append(note);

  const filterParam = new URL(location.href).searchParams.get('f');
  const urlFor = (f, q) => {
    const p = new URLSearchParams();
    if (f && f !== 'semua') p.set('f', f);
    if (q) p.set('q', q);
    const qs = p.toString();
    return qs ? `/?${qs}` : '/';
  };

  let timer = 0;
  search.addEventListener('input', () => {
    const q = search.value.trim();
    const needle = q.toLowerCase();
    let shown = 0;
    for (const c of cards) {
      const ok = c.textContent.toLowerCase().includes(needle);
      c.hidden = !ok;
      if (ok) shown += 1;
    }
    note.hidden = shown > 0 || cards.length === 0;
    chips.forEach((c) => { c.href = urlFor(c.dataset.f, q); });
    clearTimeout(timer);
    timer = setTimeout(() => history.replaceState(null, '', urlFor(filterParam, q)), 250);
  });
}
