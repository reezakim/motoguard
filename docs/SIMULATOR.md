# SIMULATOR — motor palsu yang bicara seperti tracker asli

## Kenapa begini
Alat GPS teman belum terpasang. Simulator mengirim data **dengan format yang sama** dengan aplikasi Traccar Client / tracker OsmAnd. Nanti cukup daftarkan device asli di `/armada`; aplikasi tidak diubah.

## Protokol ingest (`/ingest/osmand`)
Terima **dua bentuk**, normalisasi ke satu struktur:
1. **Query/form OsmAnd**: `id` (atau `deviceid`), `lat`, `lon`, `timestamp` (detik/ms epoch atau ISO), `speed` (**knot**), `bearing`|`heading`, `altitude`, `accuracy`, `batt` (0–100), `charge` (true/false). Parameter lain → `attrs` (simulator mengirim `ignition`, `scenario`).
2. **JSON** (Traccar Client versi baru): `{"device_id":..,"location":{"timestamp":ISO,"coords":{"latitude","longitude","speed","heading","accuracy","altitude"},"battery":{"level":0..1,"is_charging"},"is_moving"}}`. Speed di format ini **m/s** (verifikasi dengan HP sungguhan di S5; jika beda, sesuaikan + catat DECISIONS).

Validasi: device terdaftar (selain itu 404 + log), lat/lng dalam range, timestamp tidak > 5 mnt di masa depan, buang paket dengan lompatan mustahil (> 200 km/j antar titik) → tandai `attrs.outlier=true`, jangan update `unit_live`. Rate limit: abaikan > 2 paket/dtk per device.

## Geodata (S1-02, `bin/fetch-geo.php`)
- **Zona izin**: batas Kota Bandung dari Nominatim (`polygon_geojson=1`, `polygon_threshold=0.0005`), simpan `data/geo/zone-bandung.geojson`. Fallback jika jaringan gagal: poligon kasar `[[107.548,-6.885],[107.575,-6.845],[107.620,-6.840],[107.665,-6.858],[107.710,-6.880],[107.738,-6.915],[107.735,-6.945],[107.690,-6.968],[107.630,-6.972],[107.585,-6.960],[107.555,-6.935]]` (lng,lat).
- **Rute**: OSRM demo `https://router.project-osrm.org/route/v1/driving/{lng,lat;...}?overview=full&geometries=geojson`, jeda 1 dtk antar request, User-Agent jelas. Simpan `data/geo/routes/<nama>.geojson` + commit (tidak fetch saat runtime). Fallback: garis lurus antar waypoint + catat di DECISIONS.
- Atribusi wajib di peta & README: "© OpenStreetMap contributors, © CARTO, rute: OSRM".

Waypoint (lat,lng, perkiraan):
| Kode | Tempat | Koordinat |
|---|---|---|
| GRS | Garasi rental (Dipatiukur) | -6.8915, 107.6170 |
| ALN | Alun-alun Bandung | -6.9218, 107.6070 |
| GDS | Gedung Sate | -6.9025, 107.6187 |
| DGO | Simpang Dago | -6.8850, 107.6135 |
| STB | Stasiun Bandung | -6.9147, 107.6022 |
| PST | Pasteur | -6.8935, 107.5850 |
| TSM | Trans Studio Mall | -6.9254, 107.6366 |
| BBT | Buah Batu | -6.9480, 107.6330 |
| UIN | UIN SGD Cibiru | -6.9310, 107.7170 |
| CMH | Cimahi (luar zona) | -6.8722, 107.5425 |
| PDL | Padalarang (luar zona) | -6.8430, 107.4760 |
| LBG | Lembang (luar zona) | -6.8117, 107.6175 |

Rute minimal: `kota-loop-1` GRS→GDS→ALN→STB→PST→DGO→GRS, `kota-loop-2` GRS→TSM→BBT→UIN→TSM→GRS, `kota-loop-3` GRS→DGO→ALN→BBT→GDS→GRS, `keluar-padalarang` PST→CMH→PDL, `keluar-lembang` DGO→LBG, `pulang-*` kebalikan rute keluar.

## Perilaku motor (`src/Sim/Bike.php`)
- State: `parkir` (di GRS, heartbeat 30 dtk, speed 0, ignition false) → `jalan` (ikuti rute) → loop.
- Kecepatan: target 25–50 km/j acak per segmen; melambat ke ≤15 km/j di tikungan (perubahan bearing > 35°); berhenti 5–25 dtk acak tiap ~1 km ("lampu merah"); akselerasi ≤ 8 km/j per dtk.
- Kirim tiap `SIM_INTERVAL_SEC` (default 2). Jitter GPS ±3 m, `accuracy` 3–8, baterai turun 1% / 10 mnt, `charge=true` saat mesin hidup.
- `SIM_TIME_SCALE` (default 1) mempercepat waktu sewa untuk demo telat.
- Unit dengan sewa `aktif` → jalan; unit lain → parkir. Simulator membaca DB (read-only) untuk tahu sewa aktif & `sim_control`, tapi **posisi hanya dikirim via HTTP** ke `INGEST_URL` (jalur sama dengan device asli).
- Balasan JSON berisi `commands`: `engine_cut` → melambat ke 0 dalam ~5 dtk, ignition false, tetap kirim heartbeat; ack via `/ingest/commands/{id}/ack`. `engine_restore` → boleh jalan lagi.

## Skenario (`sim_control`, dipicu dari `/demo`)
| Kode | Efek |
|---|---|
| `luar_zona` | unit pindah ke rute `keluar-padalarang`, diam 3 mnt di PDL, lalu `pulang` |
| `ngebut` | 60 dtk dengan speed 80–95 km/j |
| `telat` | set `end_at` sewa unit = sekarang − 2 mnt (lewat API internal), motor tetap jalan |
| `curi_cabut_aki` | menuju PDL dengan speed tinggi, 40 dtk kemudian kirim 1 paket `batt` turun drastis + `charge=false`, lalu **berhenti mengirim** |
| `sinyal_kembali` | unit yang hilang kirim lagi dari posisi terakhir ±1 km |
| `reset` | semua unit kembali normal, alert demo di-ack otomatis |

## Perangkat asli nanti (cukup 1 paragraf di README)
Tahap 1: HP Android bekas + aplikasi **Traccar Client**, server URL `https://<domain>/ingest/osmand`, device id didaftarkan di `/armada`, disimpan di bawah jok dengan powerbank. Tahap 2: tracker GT06/SinoTrack → server Traccar → fitur *forward positions* ke `/ingest/osmand` (atau tulis adaptor).
