// Halaman Insiden Operasional (non-GPS): catat klik WA ke log tindakan.
import { api, toast } from './app.js';

document.addEventListener('click', (ev) => {
  const a = ev.target.closest('a[data-wa]');
  if (!a) return;
  api(`/api/alerts/${a.dataset.wa}/log`, { method: 'POST', body: { action: 'wa' } })
    .then(() => toast('Tindakan WA dicatat'))
    .catch((e) => toast(e.message || 'Tindakan WA gagal dicatat', 'danger'));
});
