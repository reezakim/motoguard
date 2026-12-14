// Portal Penyewa: pembaruan profil, pengajuan sewa, dan pembatalan pengajuan sendiri.
import { api, toast } from './app.js';

const profileForm = document.querySelector('[data-customer-profile]');
if (profileForm) {
  const msg = profileForm.querySelector('[data-profile-msg]');
  profileForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const body = Object.fromEntries(new FormData(profileForm).entries());
    try {
      await api('/api/customer/profile', { method: 'PATCH', body });
      toast('Profil berhasil diperbarui');
      if (msg) msg.textContent = 'Perubahan tersimpan.';
    } catch (e) {
      toast(e.message || 'Gagal memperbarui profil', 'danger');
    }
  });
}

const docForm = document.querySelector('[data-doc-upload]');
const docList = document.querySelector('[data-doc-list]');
async function refreshDocs() {
  if (!docList) return;
  try {
    const res = await api('/api/customer/documents');
    const docs = res.documents || [];
    if (!docs.length) {
      docList.innerHTML = '<p class="muted">Belum ada dokumen yang diunggah.</p>';
      return;
    }
    docList.innerHTML = '<ul class="list">' + docs.map((d) =>
      `<li><b class="mono">${d.document_type.toUpperCase()}</b> · status: <span>${d.status}</span> · ${Math.round(d.file_size_bytes / 1024)} KB</li>`,
    ).join('') + '</ul>';
  } catch {
    // Abaikan jika belum tersedia.
  }
}
if (docForm) {
  refreshDocs();
  docForm.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const fd = new FormData(docForm);
    try {
      const resp = await fetch('/api/customer/documents', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' },
        body: fd,
        credentials: 'same-origin',
      });
      const data = await resp.json();
      if (!resp.ok) throw new Error(data?.error?.message || 'Gagal mengunggah dokumen');
      toast('Dokumen terenkripsi berhasil diunggah');
      docForm.reset();
      refreshDocs();
    } catch (e) {
      toast(e.message || 'Unggah dokumen gagal', 'danger');
    }
  });
}

document.addEventListener('click', async (ev) => {
  const reqBtn = ev.target.closest('[data-request-unit]');
  if (reqBtn) {
    const unitId = Number(reqBtn.dataset.requestUnit);
    const label = reqBtn.dataset.unitLabel || 'motor';
    const note = window.prompt(`Ajukan sewa ${label}. Catatan tambahan (opsional):`, '') ?? '';
    reqBtn.disabled = true;
    try {
      const res = await api('/api/customer/rental-requests', {
        method: 'POST',
        body: {
          unit_id: unitId,
          start: reqBtn.dataset.start,
          end: reqBtn.dataset.end,
          note,
        },
      });
      toast(`Pengajuan ${res.code} terkirim. Menunggu persetujuan admin.`);
      window.location.href = '/customer/riwayat';
    } catch (e) {
      toast(e.message || 'Pengajuan sewa gagal', 'danger');
      reqBtn.disabled = false;
    }
    return;
  }

  const cancelBtn = ev.target.closest('[data-cancel-request]');
  if (cancelBtn) {
    if (!window.confirm('Batalkan pengajuan sewa ini?')) return;
    cancelBtn.disabled = true;
    try {
      await api(`/api/customer/rentals/${cancelBtn.dataset.cancelRequest}/cancel`, { method: 'POST', body: {} });
      toast('Pengajuan dibatalkan');
      window.location.reload();
    } catch (e) {
      toast(e.message || 'Gagal membatalkan pengajuan', 'danger');
      cancelBtn.disabled = false;
    }
  }
});
