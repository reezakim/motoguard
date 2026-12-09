// Ticker alert kiri-bawah: maks 3 item, "+n lagi"; strip kritis di atas top bar sampai di-ack.
import { api, esc, fmt, icon, parseUtc, toast } from './app.js';

const ICON = {
  geofence_exit: 'flag', geofence_return: 'map-pin', overspeed: 'gauge', signal_lost: 'antenna-bars-off',
  signal_back: 'antenna-bars-5', overdue: 'clock', battery_cut: 'plug-connected-x', theft_suspect: 'alert-triangle',
  engine_cut: 'engine-off', engine_restore: 'engine',
};

export function createTicker(root, { onView, onNew }) {
  const seen = new Set();
  let first = true;
  let alerts = [];

  root.addEventListener('click', async (ev) => {
    const b = ev.target.closest('button[data-act]');
    if (!b) return;
    const a = alerts.find((x) => x.id === Number(b.dataset.id));
    if (!a) return;
    if (b.dataset.act === 'view') onView(a);
    if (b.dataset.act === 'ack') {
      b.disabled = true;
      try {
        await api(`/api/alerts/${a.id}/ack`, { method: 'POST', body: {} });
        alerts = alerts.filter((x) => x.id !== a.id);
        render();
        toast('Alert ditandai ditangani');
      } catch (e) { toast(e.message, 'danger'); b.disabled = false; }
    }
  });

  function render() {
    const top = alerts.slice(0, 3);
    root.innerHTML = top.map((a) => `
      <article class="alert alert--${esc(a.severity)}">
        ${icon(ICON[a.type] ?? 'alert-circle')}
        <p class="alert__msg" title="${esc(a.message)}">${esc(a.message)}</p>
        <time class="alert__time" datetime="${esc(a.created_at)}Z">${fmt.time(parseUtc(a.created_at))}</time>
        <div class="alert__acts">
          <button class="btn btn--text" type="button" data-act="view" data-id="${a.id}">Lihat</button>
          <button class="btn btn--text" type="button" data-act="ack" data-id="${a.id}">Tandai ditangani</button>
        </div>
      </article>`).join('') + (alerts.length > 3 ? `<a class="ticker__more" href="/insiden">+${alerts.length - 3} lagi</a>` : '');
    const critical = alerts.some((a) => a.severity === 'kritis');
    let strip = document.querySelector('[data-critical-strip]');
    if (critical && !strip) {
      strip = document.createElement('div'); strip.className = 'critical-strip'; strip.dataset.criticalStrip = '';
      document.body.insertBefore(strip, document.querySelector('.topbar'));
    } else if (!critical && strip) strip.remove();
    const badge = document.querySelector('[data-open-alerts]');
    if (badge) badge.textContent = alerts.length || '';
  }

  return {
    update(list) {
      alerts = list;
      for (const a of list) {
        if (!seen.has(a.id)) { seen.add(a.id); if (!first) onNew(a); }
      }
      first = false;
      render();
    },
  };
}
