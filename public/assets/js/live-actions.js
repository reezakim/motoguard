// Tindakan di panel unit (replay rute) + pintasan skenario demo.
import { icon } from './app.js';
import { ORDER, runScenario } from './demo-run.js';

export function extraActions() {
  return [
    {
      key: 'replay',
      visible: (u) => Boolean(u.device_id),
      button: (u) => `<a class="btn" href="/replay?unit=${u.id}&amp;mins=30">${icon('history')}Replay 30 mnt</a>`,
      run() {},
    },
  ];
}

/** Shift+1..6 → skenario demo (unit terpilih, atau otomatis). Hanya bila DEMO_MODE. */
export function initShortcuts({ getSelected, config }) {
  if (!config.demo) return;
  document.addEventListener('keydown', (ev) => {
    if (!ev.shiftKey || ev.ctrlKey || ev.altKey || ev.metaKey) return;
    if (ev.target instanceof Element && ev.target.closest('input, textarea, select, [contenteditable]')) return;
    const m = /^Digit([1-6])$/.exec(ev.code);
    if (!m) return;
    ev.preventDefault();
    const code = ORDER[Number(m[1]) - 1];
    runScenario(code, code === 'reset' ? null : getSelected());
  });
}
