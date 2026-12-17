// Teks mentah hasil OCR KTP → isian form. Murni (tanpa DOM) supaya bisa dites dengan node --test.
// Prinsip: yang tidak terbaca dibiarkan kosong atau ditandai "Periksa", tidak ditebak.

const RELIGIONS = ['ISLAM', 'KRISTEN', 'KATOLIK', 'HINDU', 'BUDDHA', 'KONGHUCU'];
/** Koreksi salah baca huruf → angka. Hanya dipakai pada baris NIK. */
const NIK_FIX = { O: '0', o: '0', I: '1', l: '1', i: '1', '|': '1', '!': '1', B: '8' };
const LABELS = {
  nik: /^\W*N[I1l|]K\b\s*/i,
  name: /^\W*Nama\b\s*/i,
  birth: /^\W*Temp\S*\s*\/?\s*Tg\S*\s*Lah\S*\s*/i,
  gender: /^\W*Jen[i1l]s\s*Ke\S*\s*/i,
  address_ktp: /^\W*A[l1I]amat\b\s*/i,
  rt_rw: /^\W*RT\s*[/|Il1]?\s*RW\b\s*/i,
  kel_desa: /^\W*Ke[l1I]\s*[/|Il1]?\s*Desa\b\s*/i,
  kecamatan: /^\W*Kecamatan\b\s*/i,
  religion: /^\W*Agama\b\s*/i,
  occupation: /^\W*Pekerjaan\b\s*/i,
};

/** Tanggal lahir & jenis kelamin yang tertanam di digit 7–12 NIK (sama dengan Domain\Nik::birthFromNik). */
export function birthFromNik(nik, today = new Date()) {
  const n = String(nik).replace(/\D/g, '');
  if (n.length !== 16) return null;
  let dd = Number(n.slice(6, 8));
  const mm = Number(n.slice(8, 10));
  const yy = Number(n.slice(10, 12));
  const gender = dd > 40 ? 'P' : 'L';
  if (dd > 40) dd -= 40;
  const date = isoDate(yy <= today.getUTCFullYear() % 100 ? 2000 + yy : 1900 + yy, mm, dd);
  return date ? { date, gender } : null;
}

function isoDate(y, m, d) {
  const t = new Date(Date.UTC(y, m - 1, d));
  if (t.getUTCFullYear() !== y || t.getUTCMonth() !== m - 1 || t.getUTCDate() !== d) return null;
  return t.toISOString().slice(0, 10);
}

const dmy = (iso) => iso.split('-').reverse().join('-');

/** Isi baris setelah label, tanpa titik dua. null bila label tidak ada. */
function valueOf(lines, label) {
  const line = lines.find((l) => label.test(l));
  return line === undefined ? null : line.replace(label, '').replace(/^[:;=.\-\s]+/, '').trim();
}

/** Buang sisa bingkai/foto KTP yang ikut terbaca di ujung baris. */
function clean(value) {
  if (value === null) return '';
  // KTP dicetak huruf besar: kata berhuruf kecil di ujung adalah derau dari area foto.
  const upper = (value.match(/[A-Z]/g)?.length ?? 0) > (value.match(/[a-z]/g)?.length ?? 0) * 2;
  return (upper ? value.replace(/(?:\s+[A-Z]?[a-z]+)+\s*$/, '') : value)
    .replace(/\s{3,}.*$/, '')
    .replace(/[|~_=<>{}[\]"“”]+/g, ' ')
    .replace(/(?<=\S)\s+(?:KOTA|KABUPATEN)\s.*$/, '')
    .replace(/(?:\s+[^A-Za-z0-9)]+)+$/, '')
    .replace(/\s+/g, ' ')
    .trim();
}

function findNik(lines) {
  let raw = valueOf(lines, LABELS.nik);
  // Label gagal terbaca: cari baris yang isinya hampir seluruhnya angka.
  raw ??= lines.find((l) => (l.match(/\d/g)?.length ?? 0) >= 13 && /^[\dOoIl|!B\s:;.-]+$/.test(l)) ?? '';
  const nik = raw.replace(/[OoIli|!B]/g, (c) => NIK_FIX[c]).replace(/[^\d]/g, '');
  return nik.length >= 8 ? nik : '';
}

export function parseKtp(text, { today = new Date() } = {}) {
  const lines = String(text).split('\n').map((l) => l.trim()).filter(Boolean);
  const fields = {};
  const review = {};
  const set = (key, value) => { if (value) fields[key] = value; };

  const nik = findNik(lines);
  set('nik', nik);
  if (nik && nik.length !== 16) review.nik = `Terbaca ${nik.length} digit, harus 16.`;

  set('name', clean(valueOf(lines, LABELS.name)).replace(/[^A-Za-z .,'-]/g, '').replace(/\s+/g, ' ').replace(/[ .,'-]+$/, ''));

  const birth = valueOf(lines, LABELS.birth) ?? '';
  const dateMatch = birth.match(/(\d{2})[\s\-./]{1,3}(\d{2})[\s\-./]{1,3}(\d{4})/);
  const readDate = dateMatch ? isoDate(Number(dateMatch[3]), Number(dateMatch[2]), Number(dateMatch[1])) : null;
  set('birth_place', clean(birth.split(/[,.]|\s\d|\s\S*\d/)[0]));

  const genderLine = lines.find((l) => LABELS.gender.test(l) || /LAK.?\s*-\s*LAK|PEREMPUAN/i.test(l)) ?? '';
  const readGender = /PEREM/i.test(genderLine) ? 'P' : /LAK/i.test(genderLine.replace(LABELS.gender, '')) ? 'L' : null;

  const fromNik = birthFromNik(nik, today);
  set('birth_date', readDate ?? fromNik?.date);
  set('gender', readGender ?? fromNik?.gender);
  if (fromNik) {
    if (!readDate) review.birth_date = 'Tanggal tidak terbaca, diisi dari NIK.';
    else if (readDate !== fromNik.date) review.birth_date = `Beda dengan NIK (${dmy(fromNik.date)}).`;
    if (!readGender) review.gender = 'Tidak terbaca, diisi dari NIK.';
    else if (readGender !== fromNik.gender) review.gender = `NIK menunjukkan ${fromNik.gender === 'P' ? 'perempuan' : 'laki-laki'}.`;
  }

  set('address_ktp', clean(valueOf(lines, LABELS.address_ktp)));
  const rtRw = (valueOf(lines, LABELS.rt_rw) ?? '').match(/(\d{1,3})\s*[/|\\-]\s*(\d{1,3})/);
  if (rtRw) fields.rt_rw = `${rtRw[1].padStart(3, '0')}/${rtRw[2].padStart(3, '0')}`;
  set('kel_desa', clean(valueOf(lines, LABELS.kel_desa)));
  set('kecamatan', clean(valueOf(lines, LABELS.kecamatan)));

  const religion = clean(valueOf(lines, LABELS.religion)).split(' ')[0].toUpperCase().replace(/1/g, 'I').replace(/0/g, 'O');
  set('religion', religion);
  if (religion && !RELIGIONS.includes(religion)) review.religion = 'Tidak dikenali, cocokkan dengan KTP.';

  set('occupation', clean(valueOf(lines, LABELS.occupation)));

  return { fields, review, readable: Boolean(fields.name) || fields.nik?.length === 16 };
}
