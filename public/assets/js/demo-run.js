// Memicu skenario demo (POST /api/demo/scenario). Urutan = pintasan Shift+1..6.
import { api, toast } from './app.js';

export const ORDER = ['luar_zona', 'ngebut', 'telat', 'curi_cabut_aki', 'sinyal_kembali', 'reset'];

export async function runScenario(scenario, unitId = null) {
  try {
    const res = await api('/api/demo/scenario', { method: 'POST', body: { scenario, unit_id: unitId ? String(unitId) : '' } });
    if (scenario === 'reset') {
      const r = res.reset;
      toast(`Demo direset: ${r.alerts} alert ditangani, ${r.engines} mesin dihidupkan, ${r.rentals} sewa diperpanjang.`);
    } else {
      toast(`${res.unit.plate}: skenario dijalankan. Alert "${res.expect}" muncul ${res.wait}.`);
    }
    return res;
  } catch (err) {
    toast(err.message || 'Skenario gagal dijalankan', 'danger');
    return null;
  }
}
