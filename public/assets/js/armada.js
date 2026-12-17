// Unggah foto motor (multipart) dari panel ubah unit.
import { ApiError, toast } from './app.js';

const form = document.querySelector('[data-photo-upload]');
if (form) {
  const input = form.elements.photo;
  const preview = form.querySelector('[data-photo-preview]');
  const err = form.querySelector('[data-error-for="photo"]');
  const btn = form.querySelector('[type="submit"]');

  const showError = (msg) => { err.textContent = msg; err.hidden = !msg; };

  input.addEventListener('change', () => {
    showError('');
    const f = input.files[0];
    if (!f) return;
    if (f.size > 3 * 1024 * 1024) {
      showError(`Foto ${(f.size / 1048576).toFixed(1).replace('.', ',')} MB, maksimal 3 MB. Perkecil dulu lalu pilih lagi.`);
      input.value = '';
      return;
    }
    preview.src = URL.createObjectURL(f);
    preview.hidden = false;
    btn.disabled = false;
  });

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const f = input.files[0];
    if (!f) { showError('Pilih foto motor dulu.'); return; }
    const body = new FormData();
    body.set('photo', f, `motor.${f.name.split('.').pop()}`);
    btn.disabled = true;
    showError('');
    try {
      const res = await fetch(form.dataset.photoUpload, {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (!res.ok) throw new ApiError(res.status, data);
      toast('Foto tersimpan');
      location.reload();
    } catch (e) {
      showError(e instanceof ApiError ? (e.fields?.photo ?? e.message) : 'Unggahan gagal. Periksa koneksi lalu coba lagi.');
      btn.disabled = false;
    }
  });
}
