// Halaman /replay: peta penuh + kontrol replay untuk satu unit.
import { createMap } from './map.js';
import { createReplay } from './replay.js';

const boot = JSON.parse(document.getElementById('boot').textContent);
const m = createMap(document.getElementById('map'), boot);
const bar = document.querySelector('[data-replay]');
if (bar) createReplay(m.map, bar, { unitId: Number(bar.dataset.unit), to: bar.dataset.to || undefined, mins: Number(bar.dataset.mins) || 30 });
document.querySelector('.replay-head select')?.addEventListener('change', (ev) => ev.target.form.submit());
