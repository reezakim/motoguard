// /demo: kartu skenario + riwayat sim_control (poll 2 dtk).
import { api, esc, fmt, parseUtc } from './app.js';
import { runScenario } from './demo-run.js';

const unitSel = document.querySelector('[data-demo-unit]');
const runsEl = document.querySelector('[data-demo-runs]');
const simEl = document.querySelector('[data-demo-sim]');
const updEl = document.querySelector('[data-demo-updated]');
const STATUS = { pending: ['warn', 'Menunggu simulator'], running: ['move', 'Berjalan'], done: ['ok', 'Selesai'] };

document.querySelectorAll('[data-scenario]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const code = btn.dataset.scenario;
    if (code === 'reset' && !window.confirm('Reset demo? Semua alert terbuka ditandai ditangani.')) return;
    btn.disabled = true;
    await runScenario(code, code === 'reset' ? null : unitSel.value || null);
    btn.disabled = false;
    refresh();
  });
});

function renderRuns(runs) {
  if (!runs.length) {
    runsEl.innerHTML = '<tr><td colspan="4"><div class="empty">Belum ada skenario dijalankan. Pilih kartu di atas.</div></td></tr>';
    return;
  }
  runsEl.innerHTML = runs.map((r) => {
    const [kind, label] = STATUS[r.status] ?? ['off', r.status];
    return `<tr><td class="mono">${fmt.time(parseUtc(r.created_at))}</td><td>${esc(r.label)}</td>
      <td>${r.plate ? `<a href="/#unit-${r.unit_id}"><span class="plate">${esc(r.plate)}</span></a>` : '<span class="muted">Semua unit</span>'}</td>
      <td><span class="pill pill--${kind}">${label}</span></td></tr>`;
  }).join('');
}

async function refresh() {
  try {
    const s = await api('/api/demo/status');
    renderRuns(s.runs);
    const last = parseUtc(s.last_packet_at);
    const age = last ? Date.now() - last.getTime() : Infinity;
    simEl.textContent = age < 15000 ? `Simulator aktif · paket terakhir ${fmt.ago(age)}` : 'Simulator tidak mengirim paket. Periksa layanan simulator (docker compose logs simulator).';
    simEl.classList.toggle('bad', age >= 15000);
    updEl.textContent = `Diperbarui ${fmt.time(new Date())} WIB`;
  } catch (err) {
    runsEl.innerHTML = `<tr><td colspan="4"><div class="notice notice--danger">Gagal memuat riwayat: ${esc(err.message)}. Mencoba lagi…</div></td></tr>`;
  }
}

refresh();
setInterval(() => { if (!document.hidden) refresh(); }, 2000);

