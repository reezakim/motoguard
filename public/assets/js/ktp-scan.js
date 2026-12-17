// Scan KTP: kamera/berkas → pra-proses di canvas → Tesseract.js lokal → isi formulir pendaftaran.
// Gambar tidak keluar dari browser, kecuali petugas memilih menyimpannya sebagai lampiran.
import { ApiError, toast } from './app.js';
import { parseKtp } from './ktp-parse.js';

const VENDOR = new URL('/assets/vendor/tesseract/', location.origin).href;
const KTP_RATIO = 85.6 / 54;
const FIELDS = ['nik', 'name', 'birth_date', 'gender', 'address_ktp', 'rt_rw', 'kel_desa', 'kecamatan', 'religion', 'occupation'];
const STATUS = {
  'loading tesseract core': 'Memuat mesin baca (pertama kali beberapa detik)',
  'initializing tesseract': 'Menyiapkan mesin baca',
  'loading language traineddata': 'Memuat model bahasa Indonesia',
  'initializing api': 'Menyiapkan mesin baca',
  'recognizing text': 'Membaca KTP',
};

const root = document.querySelector('[data-scan]');
const form = document.getElementById('renter-form');

if (root && form) {
  const el = (name) => root.querySelector(`[data-scan-${name}]`);
  const [stage, video, preview, openBtn, shootBtn, retryBtn, cancelBtn, progress, status, message, keep] = [
    'stage', 'video', 'preview', 'open', 'shoot', 'retry', 'cancel', 'progress', 'status', 'message', 'keep',
  ].map(el);
  const bar = progress.querySelector('progress');
  const files = [...root.querySelectorAll('[data-scan-file]')];
  const filled = new Map(); // nama field → nilai yang diisi scan terakhir
  let stream = null;
  let photo = null; // canvas berwarna, untuk pratinjau dan lampiran
  let busy = false;
  let workerPromise = null;

  const say = (text, kind = '') => {
    message.hidden = !text;
    message.textContent = text;
    message.className = `notice${kind ? ` notice--${kind}` : ''}`;
  };

  const show = (mode) => {
    stage.hidden = mode !== 'camera';
    shootBtn.hidden = mode !== 'camera';
    cancelBtn.hidden = mode !== 'camera';
    openBtn.hidden = mode !== 'idle';
    retryBtn.hidden = mode !== 'photo';
    preview.hidden = mode !== 'photo';
  };

  const stopCamera = () => {
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
    video.srcObject = null;
  };

  const openCamera = async () => {
    say('');
    if (!navigator.mediaDevices?.getUserMedia) {
      say('Browser ini tidak bisa membuka kamera. Unggah berkas foto KTP.', 'warn');
      return;
    }
    openBtn.disabled = true;
    try {
      stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false,
      });
      video.srcObject = stream;
      show('camera');
      await video.play();
      shootBtn.focus();
    } catch (err) {
      stopCamera();
      show('idle');
      const why = {
        NotAllowedError: 'Izin kamera ditolak. Izinkan kamera lewat ikon di bilah alamat, atau unggah berkas foto.',
        NotFoundError: 'Tidak ada kamera di perangkat ini. Unggah berkas foto KTP.',
        OverconstrainedError: 'Tidak ada kamera di perangkat ini. Unggah berkas foto KTP.',
      };
      say(why[err.name] ?? 'Kamera gagal dibuka, mungkin dipakai aplikasi lain. Unggah berkas foto KTP.', 'warn');
    } finally {
      openBtn.disabled = false;
    }
  };

  const draw = (source, sx, sy, sw, sh, width) => {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = Math.round((sh * width) / sw);
    canvas.getContext('2d', { willReadFrequently: true }).drawImage(source, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
    return canvas;
  };

  /** Lebar 1400 px, abu-abu, kontras diregangkan antara persentil 2 dan 98. */
  const preprocess = (source) => {
    const canvas = draw(source, 0, 0, source.width, source.height, 1400);
    const ctx = canvas.getContext('2d');
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const px = img.data;
    const histogram = new Uint32Array(256);
    for (let i = 0; i < px.length; i += 4) {
      const gray = Math.round(px[i] * 0.299 + px[i + 1] * 0.587 + px[i + 2] * 0.114);
      px[i] = gray;
      histogram[gray]++;
    }
    const percentile = (p) => {
      let left = (px.length / 4) * p;
      let v = 0;
      while (v < 255 && (left -= histogram[v]) > 0) v++;
      return v;
    };
    const lo = percentile(0.02);
    const range = Math.max(1, percentile(0.98) - lo);
    for (let i = 0; i < px.length; i += 4) px[i] = px[i + 1] = px[i + 2] = ((px[i] - lo) * 255) / range;
    ctx.putImageData(img, 0, 0);
    return canvas;
  };

  const loadScript = (src) => new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = src;
    script.onload = resolve;
    script.onerror = () => { script.remove(); reject(new Error('Gagal memuat mesin baca')); };
    document.head.append(script);
  });

  const getWorker = () => {
    workerPromise ??= (async () => {
      if (!window.Tesseract) await loadScript(`${VENDOR}tesseract.min.js`);
      return window.Tesseract.createWorker('ind', 1, {
        workerPath: `${VENDOR}worker.min.js`,
        corePath: VENDOR,
        langPath: VENDOR.replace(/\/$/, ''),
        cacheMethod: 'none',
        logger: (m) => {
          if (STATUS[m.status]) status.textContent = STATUS[m.status];
          bar.value = m.progress ?? 0;
        },
        errorHandler: () => {},
      });
    })().catch((err) => { workerPromise = null; throw err; });
    return workerPromise;
  };

  const inputsOf = (name) => [...form.querySelectorAll(`[name="${name}"]`)];
  const valueOf = (name) => (name === 'gender' ? form.querySelector('[name="gender"]:checked')?.value ?? '' : form.elements[name].value);
  const setValue = (name, value) => {
    if (name === 'gender') inputsOf(name).forEach((r) => { r.checked = r.value === value; });
    else {
      const input = form.elements[name];
      input.value = input.maxLength > 0 ? value.slice(0, input.maxLength) : value;
    }
  };

  const unmark = (name) => {
    const field = inputsOf(name)[0].closest('.field');
    field.querySelector('.scan-tag')?.remove();
    field.querySelector('.scan-note')?.remove();
  };

  const mark = (name, note) => {
    unmark(name);
    const field = inputsOf(name)[0].closest('.field');
    const tag = document.createElement('span');
    tag.className = `scan-tag${note ? ' scan-tag--check' : ''}`;
    tag.textContent = note ? 'Periksa' : 'dari scan';
    field.querySelector('.field__label').append(tag);
    if (note) {
      const hint = document.createElement('span');
      hint.className = 'field__hint scan-note';
      hint.textContent = note;
      field.append(hint);
    }
  };

  const apply = ({ fields, review }) => {
    // Isian dari scan sebelumnya yang belum diubah petugas dibuang dulu, agar tidak tercampur dua KTP.
    filled.forEach((value, name) => { if (valueOf(name) === value) setValue(name, ''); unmark(name); });
    filled.clear();
    FIELDS.forEach((name) => {
      if (!fields[name]) return;
      setValue(name, fields[name]);
      filled.set(name, valueOf(name));
      mark(name, review[name]);
    });
    form.dispatchEvent(new Event('input', { bubbles: true }));
    return filled.size;
  };

  const read = async (canvas) => {
    if (busy) return;
    busy = true;
    photo = canvas;
    preview.width = canvas.width;
    preview.height = canvas.height;
    preview.getContext('2d').drawImage(canvas, 0, 0);
    show('photo');
    if (keep) keep.hidden = false;
    say('');
    progress.hidden = false;
    status.textContent = 'Memuat mesin baca (pertama kali beberapa detik)';
    bar.value = 0;
    retryBtn.disabled = true;
    files.forEach((f) => { f.disabled = true; });
    try {
      const worker = await getWorker();
      const { data } = await worker.recognize(preprocess(canvas));
      const result = parseKtp(data.text);
      if (!result.readable) {
        apply({ fields: {}, review: {} });
        say('KTP tidak terbaca. Hindari pantulan cahaya, pegang lurus sampai memenuhi bingkai, lalu coba lagi. Bisa juga isi formulir manual.', 'warn');
      } else {
        const count = apply(result);
        const check = Object.keys(result.review).length;
        say(`${count} isian terisi dari scan${check ? `, ${check} perlu diperiksa` : ''}. Cocokkan dengan KTP sebelum menyimpan.`, check ? 'warn' : 'ok');
      }
    } catch {
      say('Mesin baca gagal dijalankan. Periksa koneksi lalu coba lagi, atau isi formulir manual.', 'danger');
    } finally {
      busy = false;
      progress.hidden = true;
      retryBtn.disabled = false;
      files.forEach((f) => { f.disabled = false; });
    }
  };

  openBtn.addEventListener('click', openCamera);
  cancelBtn.addEventListener('click', () => { stopCamera(); show(photo ? 'photo' : 'idle'); });
  retryBtn.addEventListener('click', openCamera);
  shootBtn.addEventListener('click', () => {
    const { videoWidth: vw, videoHeight: vh } = video;
    if (!vw) return;
    // Bagian yang terlihat di layar (object-fit: cover pada bingkai rasio KTP).
    let w = vw;
    let h = vw / KTP_RATIO;
    if (h > vh) { h = vh; w = vh * KTP_RATIO; }
    const canvas = draw(video, (vw - w) / 2, (vh - h) / 2, w, h, Math.min(2000, Math.round(w)));
    stopCamera();
    read(canvas);
  });
  files.forEach((input) => input.addEventListener('change', async () => {
    const file = input.files[0];
    if (!file) return;
    stopCamera();
    try {
      const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const canvas = draw(bitmap, 0, 0, bitmap.width, bitmap.height, Math.min(2000, bitmap.width));
      bitmap.close();
      await read(canvas);
    } catch {
      say('Berkas tidak bisa dibuka sebagai gambar. Pakai JPG, PNG, atau WebP.', 'warn');
    } finally {
      input.value = '';
    }
  }));
  window.addEventListener('pagehide', stopCamera);

  // Petugas mengubah isian → tanda scan hilang.
  const edited = (ev) => {
    const name = ev.target.name;
    if (!filled.has(name)) return;
    filled.delete(name);
    unmark(name);
  };
  form.addEventListener('input', edited);
  form.addEventListener('change', edited);

  // Setelah penyewa tersimpan, unggah foto bila diminta, baru pindah halaman.
  form.addEventListener('api:success', (ev) => {
    if (!photo || !keep || keep.hidden || !keep.querySelector('input').checked) return;
    const { id } = ev.detail;
    const target = form.dataset.redirect.replace('{id}', id);
    delete form.dataset.redirect; // ditahan sampai unggahan selesai
    const save = form.querySelector('[type="submit"]');
    queueMicrotask(() => { save.disabled = true; });
    upload(id).then(() => { location.href = target; }).catch((err) => {
      const summary = form.querySelector('[data-form-error]');
      const link = document.createElement('a');
      link.href = target;
      link.textContent = 'Buka data penyewa';
      summary.textContent = `Penyewa tersimpan, tetapi foto KTP gagal diunggah (${err instanceof ApiError ? err.message : 'koneksi terputus'}). `;
      summary.append(link, ' lalu unggah ulang di sana.');
      summary.hidden = false;
      toast('Foto KTP belum tersimpan', 'danger');
    });
  });

  const upload = async (renterId) => {
    const blob = await new Promise((resolve) => { photo.toBlob(resolve, 'image/jpeg', 0.9); });
    const body = new FormData();
    body.set('document_type', 'ktp');
    body.set('file', blob, 'lampiran.jpg');
    const res = await fetch(`/api/admin/renters/${Number(renterId)}/documents`, {
      method: 'POST',
      body,
      headers: { Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content },
      credentials: 'same-origin',
    });
    if (!res.ok) throw new ApiError(res.status, await res.json().catch(() => null));
  };
}
