<?php
require_once __DIR__ . '/api/TelematicsService.php';
$service = new TelematicsService();
$initialData = $service->getVehicleTelemetry('D4521ABC');
$v = $initialData['vehicle'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MOTO-GUARD | SPK Telematics Command Center</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-shell">
    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="2">
                    <path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>
                </svg>
            </div>
            <div>
                <div class="brand-title">MOTO-GUARD</div>
                <div class="brand-sub">SPK TELEMATICS</div>
            </div>
        </div>

        <div class="mesh-status">
            <span class="dot green"></span>
            <span class="mesh-label">IoT Mesh Online</span>
            <span class="mesh-val">99.8%</span>
        </div>

        <nav class="nav-menu">
            <a href="#" class="nav-item active" data-tab="dashboard">
                <span class="nav-icon">◎</span> Dashboard & Live Tracking
            </a>
            <a href="#" class="nav-item" data-tab="risk">
                <span class="nav-icon">📊</span> Verifikasi & Skor Risiko
            </a>
            <a href="#" class="nav-item" data-tab="history">
                <span class="nav-icon">📄</span> Riwayat Sewa
            </a>
            <a href="#" class="nav-item" data-tab="incident">
                <span class="nav-icon">⚠️</span> Incident Center
            </a>
            <a href="#" class="nav-item" data-tab="blacklist">
                <span class="nav-icon">🚫</span> Database Blacklist
            </a>
            <a href="#" class="nav-item" data-tab="geofence">
                <span class="nav-icon">⚙️</span> Pengaturan & Geofence
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="engine-row">
                <span>SPK Engine v4.2</span>
                <span class="text-green">READY</span>
            </div>
            <div class="polling-card">
                <div class="polling-icon">📡</div>
                <div>
                    <div class="polling-title">GPS Polling: 1s</div>
                    <div class="polling-sub">Cellular 4G Cat-M1</div>
                </div>
            </div>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-wrapper">
        <!-- TOP HEADER -->
        <header class="topbar">
            <div class="fleet-pills">
                <span class="label">FLEET STATUS:</span>
                <span class="pill">Total: <strong>24</strong></span>
                <span class="pill"><span class="dot green"></span> Aktif: <strong class="text-green">18</strong></span>
                <span class="pill"><span class="dot red"></span> Luar Zona: <strong class="text-red">1</strong></span>
                <span class="pill"><span class="dot yellow"></span> Siaga/Off: <strong class="text-yellow">2</strong></span>
            </div>

            <div class="topbar-right">
                <div class="clock-box">🕒 UTC+7 <span id="live-clock">14:32:08 WIB</span></div>
                <button class="icon-btn" title="Notifikasi">🔔<span class="notif-dot"></span></button>
                <div class="user-profile">
                    <div class="user-info">
                        <div class="user-role">Fleet Controller</div>
                        <div class="user-level">Dispatch L1</div>
                    </div>
                    <div class="avatar">👤</div>
                </div>
            </div>
        </header>

        <!-- VEHICLE IDENTITY BAR -->
        <section class="vehicle-header">
            <div class="vh-left">
                <div class="motor-avatar">
                    🏍️<span class="status-badge-dot red" id="vh-dot"></span>
                </div>
                <div>
                    <div class="vh-title-row">
                        <h1 id="vh-model"><?= htmlspecialchars($v['model']) ?></h1>
                        <span class="plate-badge" id="vh-plate"><?= htmlspecialchars($v['plate']) ?></span>
                        <span class="violation-badge" id="vh-status-badge">
                            <span class="dot red"></span> <?= htmlspecialchars($v['status']) ?>
                        </span>
                    </div>
                    <div class="vh-meta">
                        <span>👤 <strong id="vh-renter"><?= htmlspecialchars($v['renter']['name']) ?></strong> (NIK: <span id="vh-nik"><?= htmlspecialchars($v['renter']['nik']) ?></span>)</span>
                        <span>/</span>
                        <span>📅 <span id="vh-period"><?= htmlspecialchars($v['renter']['period']) ?></span> <strong class="text-yellow" id="vh-day"><?= htmlspecialchars($v['renter']['day_info']) ?></strong></span>
                        <span>/</span>
                        <span>🛡️ Paket Perjanjian: <strong class="text-green" id="vh-package"><?= htmlspecialchars($v['renter']['package']) ?></strong></span>
                    </div>
                </div>
            </div>

            <div class="vh-right">
                <div class="status-chip green-chip">
                    <span class="dot green"></span> <span id="vh-movement"><?= htmlspecialchars($v['movement_status']) ?></span> <strong id="vh-speed-chip"><?= $v['telemetry']['speed'] ?> km/h</strong>
                </div>
                <div class="status-chip dark-chip">
                    📡 <span id="vh-device"><?= htmlspecialchars($v['device']) ?></span> <span class="badge-online">ONLINE</span>
                </div>
                <div class="status-chip dark-chip">
                    ↻ Update: <span id="vh-update"><?= htmlspecialchars($v['last_update']) ?></span>
                </div>
            </div>
        </section>

        <!-- DASHBOARD GRID -->
        <div class="dashboard-grid">
            <!-- KOLOM KIRI: PETA & ARMADA TERDEKAT -->
            <div class="left-column">
                <div class="map-card">
                    <div class="map-overlay-top">
                        <div class="zone-pill">
                            <span class="dot green"></span>
                            <div>
                                <div class="zone-title">ZONA KESEPAKATAN RESMI</div>
                                <div class="zone-sub">Kota Bandung (Geofence #BDG-CORE)</div>
                            </div>
                        </div>
                        <div class="map-modes">
                            <button class="mode-btn active" data-mode="vektor">Vektor</button>
                            <button class="mode-btn" data-mode="satelit">Satelit</button>
                            <button class="mode-btn" data-mode="heatmap">Heatmap <span class="dot yellow"></span></button>
                        </div>
                    </div>

                    <!-- INTERACTIVE SVG/CANVAS TELEMETRY MAP -->
                    <div class="map-viewport" id="map-viewport">
                        <svg id="telemetry-map" viewBox="0 0 800 500" preserveAspectRatio="xMidYMid slice">
                            <defs>
                                <pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse">
                                    <path d="M 40 0 L 0 0 0 40" fill="none" stroke="#162235" stroke-width="1"/>
                                </pattern>
                            </defs>
                            <rect width="800" height="500" fill="#09111e"/>
                            <rect width="800" height="500" fill="url(#grid)"/>

                            <!-- Jalan Arteri Simulasi -->
                            <path d="M 0 260 Q 300 240 800 180" stroke="#1a2942" stroke-width="5" fill="none"/>
                            <path d="M 280 0 L 340 500" stroke="#152238" stroke-width="3" fill="none"/>
                            <path d="M 520 0 L 490 500" stroke="#152238" stroke-width="3" fill="none"/>

                            <!-- Geofence Polygon Kota Bandung -->
                            <polygon id="geofence-poly"
                                points="180,120 480,95 620,210 560,390 210,410 110,270"
                                fill="rgba(16, 185, 129, 0.05)"
                                stroke="#10b981"
                                stroke-width="2"
                                stroke-dasharray="6,6"/>

                            <!-- Pusat Rental Dipatiukur -->
                            <g transform="translate(310, 250)">
                                <circle r="5" fill="#10b981"/>
                                <rect x="-75" y="-34" width="150" height="22" rx="4" fill="#132238" stroke="#233858"/>
                                <text x="0" y="-20" fill="#34d399" font-size="10" font-family="Inter" text-anchor="middle">🏠 Pusat Rental (Dipatiukur)</text>
                            </g>

                            <!-- Rute Perjalanan Motor (Cyan Line) -->
                            <polyline id="route-track"
                                points="310,250 365,280 390,235 495,215 585,196 635,185"
                                fill="none" stroke="#22d3ee" stroke-width="2.5"/>

                            <!-- Titik Pelanggaran Batas Keluar -->
                            <g id="breach-marker" transform="translate(585, 196)">
                                <circle r="10" fill="rgba(239,68,68,0.25)"/>
                                <circle r="4" fill="#ef4444"/>
                                <line x1="0" y1="0" x2="0" y2="-32" stroke="#f59e0b" stroke-width="1"/>
                                <rect x="-32" y="-64" width="76" height="32" rx="4" fill="#92400e" stroke="#f59e0b"/>
                                <text x="6" y="-51" fill="#fef3c7" font-size="9" text-anchor="middle">Batas Keluar</text>
                                <text x="6" y="-39" fill="#fde68a" font-size="9" font-weight="bold" text-anchor="middle">• 11:13 WIB</text>
                            </g>

                            <!-- Posisi Realtime Kendaraan -->
                            <g id="vehicle-pin" transform="translate(635, 185)">
                                <circle r="14" fill="rgba(239, 68, 68, 0.25)" class="pulse-ring"/>
                                <circle r="6" fill="#ef4444" stroke="#fff" stroke-width="1.5"/>
                            </g>
                        </svg>

                        <!-- Map Controls -->
                        <div class="map-controls">
                            <button id="zoom-in">+</button>
                            <button id="zoom-out">−</button>
                            <button id="recenter">⌖</button>
                            <button id="fullscreen">⛶</button>
                        </div>

                        <!-- Bottom Telemetry Bar -->
                        <div class="map-bottom-bar">
                            <div>
                                <div class="meta-label">LAT / LONG REALTIME</div>
                                <div class="meta-val mono" id="coord-display">-6.839812, 107.472190</div>
                            </div>
                            <div>
                                <div class="meta-label">HEADING / ARAH</div>
                                <div class="meta-val text-blue" id="heading-display">284° Barat Laut</div>
                            </div>
                            <div class="hdop-pill" id="hdop-display">
                                📶 HDOP: 0.8 (Excellent)
                            </div>
                        </div>
                    </div>
                </div>

                <!-- NAVIGASI CEPAT ARMADA -->
                <div class="nearby-section">
                    <div class="nearby-header">
                        <span>NAVIGASI CEPAT ARMADA AKTIF (3 TERDEKAT)</span>
                        <a href="#" class="link-blue">Lihat Semua (24)</a>
                    </div>
                    <div class="nearby-grid" id="nearby-fleet-container">
                        <!-- Diisi secara dinamis via JS / PHP -->
                    </div>
                </div>
            </div>

            <!-- KOLOM KANAN: TELEMETRI, SPK R4 & DISPATCHER -->
            <div class="right-column">
                <!-- 4 KPI CARDS -->
                <div class="kpi-grid">
                    <div class="kpi-card">
                        <div class="kpi-top">
                            <span>STATUS MESIN</span>
                            <span class="text-green">🔑</span>
                        </div>
                        <div class="kpi-main" id="kpi-engine">
                            <span class="dot green"></span> ON / Nyala
                        </div>
                        <div class="kpi-sub">Kontak ACC Aktif</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-top">
                            <span>KECEPATAN SAAT INI</span>
                            <span class="text-blue">⏱️</span>
                        </div>
                        <div class="kpi-main">
                            <span class="big-num text-blue" id="kpi-speed">42</span> <span class="unit">km/jam</span>
                        </div>
                        <div class="kpi-sub text-green">✓ Batas aman: 70 km/j</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-top">
                            <span>BATERAI IOT & AKI</span>
                            <span class="text-green">🔋</span>
                        </div>
                        <div class="kpi-main">
                            <span class="big-num text-green" id="kpi-battery">98%</span> <span class="unit">Backup</span>
                        </div>
                        <div class="kpi-sub" id="kpi-voltage">Voltase Aki: 12.6V (Normal)</div>
                    </div>

                    <div class="kpi-card">
                        <div class="kpi-top">
                            <span>KONEKTIVITAS GPS</span>
                            <span class="text-blue">📡</span>
                        </div>
                        <div class="kpi-main">
                            <strong id="kpi-network">4G LTE</strong> <span class="text-green text-sm" id="kpi-signal">Sangat Kuat</span>
                        </div>
                        <div class="kpi-sub" id="kpi-sat">18 Satelit (Akurasi: 2.8m)</div>
                    </div>
                </div>

                <!-- PENEGAKAN ATURAN SPK R4 -->
                <div class="spk-card">
                    <div class="spk-header">
                        <div class="spk-icon">🧮</div>
                        <div>
                            <h3>PENEGAKAN ATURAN SPK R4</h3>
                            <p>Batas Zona Geofence & Kompensasi Tarif</p>
                        </div>
                        <span class="zone-tag red-tag" id="spk-zone-tag">Zona 2 - Luar Kota</span>
                    </div>

                    <div class="spk-metrics">
                        <div class="spk-row">
                            <span>🕒 Deteksi Pertama Melanggar:</span>
                            <strong id="spk-detected">11:13 WIB (Tol Padalarang)</strong>
                        </div>
                        <div class="spk-row">
                            <span>⏱️ Durasi di Luar Zona:</span>
                            <strong class="text-yellow" id="spk-duration">3 Jam 15 Menit</strong>
                        </div>
                        <div class="spk-row">
                            <span>📏 Jarak Deviansi Perimeter:</span>
                            <strong class="text-red" id="spk-deviation">18.4 Km dari Garis Batas</strong>
                        </div>
                    </div>

                    <!-- KALKULATOR BIAYA EKSTRA -->
                    <div class="calculator-box">
                        <div class="calc-header">
                            <span>KALKULATOR BIAYA EKSTRA OTOMATIS</span>
                            <span class="r4-badge">R4-AUTO</span>
                        </div>
                        <div class="calc-body">
                            <div>
                                <div class="calc-label">Tarif Jam Luar Zona:</div>
                                <div class="calc-rate">Rp 20.000 <small>/ jam</small></div>
                            </div>
                            <div class="text-right">
                                <div class="calc-label text-yellow">Biaya Akumulasi (<span id="calc-hours">3.75</span> Jam):</div>
                                <div class="calc-total text-yellow" id="calc-total">Rp 75.000</div>
                            </div>
                        </div>
                        <div class="calc-footer">
                            <span class="text-green">🧾 Penagihan: Masuk Settlement Akhir Sewa</span>
                            <span class="status-pending">Status: Pending Pay</span>
                        </div>
                    </div>

                    <!-- LOG OTOMATISASI -->
                    <div class="log-box">
                        <div class="log-title">LOG OTOMATISASI SISTEM:</div>
                        <div id="system-logs">
                            <div class="log-item">
                                <span class="text-green">✓ WA Peringatan R4 ke 0812*********89</span>
                                <span class="log-time">11:15 WIB</span>
                            </div>
                            <div class="log-item">
                                <span class="text-green">✓ Respons Renter: Terbaca (Centang Biru)</span>
                                <span class="log-time">11:19 WIB</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TINDAKAN CEPAT & ESKALASI -->
                <div class="action-card">
                    <div class="action-title">TINDAKAN CEPAT & ESKALASI DISPATCHER</div>
                    <div class="action-buttons-row">
                        <button class="btn-secondary" onclick="triggerDispatchAction('RIWAYAT_RUTE')">🔀 Riwayat Rute</button>
                        <button class="btn-secondary" onclick="triggerDispatchAction('ULANGI_NOTIF_WA')">📣 Ulangi Notif</button>
                        <button class="btn-whatsapp" onclick="triggerDispatchAction('WA_CALL_RENTER')">📞 WA Call Renter</button>
                    </div>

                    <button class="btn-emergency" onclick="triggerEmergencyCutOff()">
                        <div class="emg-icon">⏻</div>
                        <div class="emg-text">
                            <strong>INVESTIGASI CEPAT & ALERT DARURAT</strong>
                            <span>Eskalasi ke Layar 4 Incident Center (Engine Cut-off / Tim Lapangan)</span>
                        </div>
                        <span class="emg-arrow">→</span>
                    </button>
                </div>
            </div>
        </div>
    </main>
</div>

<!-- TOAST NOTIFICATION -->
<div id="toast-container" class="toast-container"></div>

<script>
    window.INITIAL_PAYLOAD = <?= json_encode($initialData) ?>;
</script>
<script src="assets/js/app.js"></script>
</body>
</html>