# DECISIONS (1 baris per keputusan: tanggal — keputusan — alasan)
- 2026-12-09 — PHP tanpa framework, dipertahankan dari kode legacy — tim teman sudah menulis PHP; mudah dijelaskan di laporan CT.
- 2026-12-09 — Data posisi dari simulator berprotokol OsmAnd — alat GPS belum terpasang; device asli bisa masuk tanpa ubah kode.
- 2026-12-09 — Polling 2 dtk + interpolasi, bukan WebSocket/SSE — Apache prefork + Cloudflare Tunnel lebih sederhana; terlihat sama mulusnya.
- 2026-12-09 — Biaya R4 murni `ceil(menit/15)*0.25*tarif` — legacy punya pengecualian hardcode 195 mnt → 3,75 jam; dibuang karena tidak konsisten.
- 2026-12-09 — Tile CARTO Positron/Dark Matter — gratis untuk demo non-komersial, label kalem sehingga warna status menonjol.
- 2026-12-09 — bin/worker.php & bin/simulator.php placeholder idle sampai S1/S4 — agar compose up S0 tidak restart-loop.
