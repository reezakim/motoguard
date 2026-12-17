// Jalankan: node --test tests/js/*.test.mjs
// Semua teks di bawah FIKTIF, meniru keluaran OCR. Bukan data KTP asli.
import test from 'node:test';
import assert from 'node:assert/strict';
import { birthFromNik, parseKtp } from '../../public/assets/js/ktp-parse.js';

const today = new Date('2026-12-17T00:00:00Z');
const parse = (text) => parseKtp(text, { today });

const BERSIH = `PROVINSI JAWA BARAT
KOTA BANDUNG
NIK : 3273015708990002
Nama : SITI CONTOH LESTARI
Tempat/Tgl Lahir : BANDUNG, 17-08-1999
Jenis Kelamin : PEREMPUAN    Gol. Darah : O
Alamat : JL. CONTOH RAYA NO. 12
RT/RW : 003/005
Kel/Desa : SUKAMAJU
Kecamatan : COBLONG
Agama : ISLAM
Status Perkawinan : BELUM KAWIN
Pekerjaan : PELAJAR/MAHASISWA
Kewarganegaraan : WNI
Berlaku Hingga : SEUMUR HIDUP`;

test('teks bersih: semua field terbaca tanpa tanda periksa', () => {
  const r = parse(BERSIH);
  assert.deepEqual(r.fields, {
    nik: '3273015708990002',
    name: 'SITI CONTOH LESTARI',
    birth_place: 'BANDUNG',
    birth_date: '1999-08-17',
    gender: 'P',
    address_ktp: 'JL. CONTOH RAYA NO. 12',
    rt_rw: '003/005',
    kel_desa: 'SUKAMAJU',
    kecamatan: 'COBLONG',
    religion: 'ISLAM',
    occupation: 'PELAJAR/MAHASISWA',
  });
  assert.deepEqual(r.review, {});
  assert.equal(r.readable, true);
});

test('NIK berantakan: O, I, l, B dikoreksi hanya di baris NIK', () => {
  const r = parse(`NlK ; 32730l I2O39BOOO4
Nama ; BOBI ILHAM OKTAVIAN
Tempat/Tgl Lahir ; BOGOR. 12 03 1998
Jenis Kelamin ; LAKl-LAKI   Gol Darah ; B
Alamat ; KP. OBOR BLOK B1
RTIRW ; 1/12
Kel/Desa ; BOJONG
Kecamatan ; IBUN
Agama ; 1SLAM`);
  assert.equal(r.fields.nik, '3273011203980004');
  assert.equal(r.fields.name, 'BOBI ILHAM OKTAVIAN');
  assert.equal(r.fields.birth_date, '1998-03-12');
  assert.equal(r.fields.gender, 'L');
  assert.equal(r.fields.address_ktp, 'KP. OBOR BLOK B1');
  assert.equal(r.fields.rt_rw, '001/012');
  assert.equal(r.fields.religion, 'ISLAM');
  assert.deepEqual(r.review, {});
});

test('tanggal dan gender yang bertentangan dengan NIK ditandai Periksa', () => {
  const r = parse(`NIK : 3204124101000007
Nama : DEWI FIKTIF
Tempat/Tgl Lahir : CIMAHI, 07-01-2000
Jenis Kelamin : LAKI-LAKI`);
  assert.equal(r.fields.birth_date, '2000-01-07');
  assert.equal(r.fields.gender, 'L');
  assert.match(r.review.birth_date, /NIK.*01-01-2000/);
  assert.match(r.review.gender, /NIK.*perempuan/i);
});

test('tanggal dan gender yang tidak terbaca diambil dari NIK lalu ditandai', () => {
  const r = parse(`PROVINSI JAWA BARAT
  NIK   3273 0156 0895 0003
Nama : RINA UJI COBA   ~ |
Tempat/Tgl Lahir : BANDUNG, l?-0#-1995
Pekerjaan : KARYAWAN SWASTA   KOTA BANDUNG
Kecamatan : LENGKONG .`);
  assert.equal(r.fields.nik, '3273015608950003');
  assert.equal(r.fields.name, 'RINA UJI COBA');
  assert.equal(r.fields.birth_date, '1995-08-16');
  assert.equal(r.fields.gender, 'P');
  assert.match(r.review.birth_date, /dari NIK/);
  assert.match(r.review.gender, /dari NIK/);
  assert.equal(r.fields.occupation, 'KARYAWAN SWASTA');
  assert.equal(r.fields.kecamatan, 'LENGKONG');
});

test('NIK kurang digit dan teks sampah: ditandai, bukan ditebak', () => {
  const pendek = parse(`NIK : 32730156089
Nama : ASEP`);
  assert.equal(pendek.fields.nik, '32730156089');
  assert.match(pendek.review.nik, /11 digit/);
  assert.equal(pendek.fields.birth_date, undefined);

  const sampah = parse('~~ ||| .. :: \n 8 oo ;');
  assert.deepEqual(sampah.fields, {});
  assert.equal(sampah.readable, false);
});

test('sisa area foto di ujung baris dibuang, isi bercampur huruf kecil dibiarkan', () => {
  const r = parse(`Nama : DEWI MISAL ANGGRAENI Sera
Alamat : GG. SPESIMEN Ill NO. 7 Sa ii
Pekerjaan : Wiraswasta`);
  assert.equal(r.fields.name, 'DEWI MISAL ANGGRAENI');
  assert.equal(r.fields.address_ktp, 'GG. SPESIMEN Ill NO. 7');
  assert.equal(r.fields.occupation, 'Wiraswasta');
});

test('birthFromNik: perempuan +40, abad dipilih dari tahun berjalan, tanggal mustahil ditolak', () => {
  assert.deepEqual(birthFromNik('3273015708990002', today), { date: '1999-08-17', gender: 'P' });
  assert.deepEqual(birthFromNik('3273010101260001', today), { date: '2026-01-01', gender: 'L' });
  assert.equal(birthFromNik('3273013102000001', today), null);
  assert.equal(birthFromNik('123', today), null);
});
