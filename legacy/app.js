class MotoGuardTelematics {
    constructor(initialData) {
        this.state = initialData;
        this.currentVehicleId = initialData.vehicle.id;
        this.zoomLevel = 1;
        this.init();
    }

    init() {
        this.startClock();
        this.renderNearbyFleet(this.state.nearby_fleet);
        this.bindEvents();
        this.startTelemetryStream();
    }

    startClock() {
        const clockEl = document.getElementById('live-clock');
        setInterval(() => {
            const now = new Date();
            clockEl.textContent = now.toLocaleTimeString('id-ID', { hour12: false }) + ' WIB';
        }, 1000);
    }

    bindEvents() {
        // Mode Peta (Vektor / Satelit / Heatmap)
        document.querySelectorAll('.mode-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                document.querySelectorAll('.mode-btn').forEach(b => b.classList.remove('active'));
                e.currentTarget.classList.add('active');
                const mode = e.currentTarget.dataset.mode;
                const mapSvg = document.getElementById('telemetry-map');
                
                if (mode === 'satelit') {
                    mapSvg.style.filter = 'contrast(1.25) saturate(1.4) hue-rotate(15deg)';
                } else if (mode === 'heatmap') {
                    mapSvg.style.filter = 'hue-rotate(140deg) saturate(1.8)';
                } else {
                    mapSvg.style.filter = 'none';
                }
                this.showToast(`Tampilan peta diubah ke mode: ${mode.toUpperCase()}`);
            });
        });

        // Kontrol Zoom Peta SVG
        const mapSvg = document.getElementById('telemetry-map');
        document.getElementById('zoom-in').addEventListener('click', () => {
            this.zoomLevel = Math.min(this.zoomLevel + 0.15, 1.8);
            mapSvg.style.transform = `scale(${this.zoomLevel})`;
        });

        document.getElementById('zoom-out').addEventListener('click', () => {
            this.zoomLevel = Math.max(this.zoomLevel - 0.15, 1);
            mapSvg.style.transform = `scale(${this.zoomLevel})`;
        });

        document.getElementById('recenter').addEventListener('click', () => {
            this.zoomLevel = 1;
            mapSvg.style.transform = 'scale(1)';
            this.showToast('Peta dikembalikan ke titik pusat koordinat unit.');
        });
    }

    renderNearbyFleet(fleetList) {
        const container = document.getElementById('nearby-fleet-container');
        container.innerHTML = fleetList.map(item => {
            const dotClass = item.status_type === 'danger' ? 'red' : (item.status_type === 'warning' ? 'yellow' : 'green');
            const textClass = item.status_type === 'danger' ? 'text-red' : (item.status_type === 'warning' ? 'text-yellow' : 'text-green');
            const isActive = item.id === this.currentVehicleId ? 'active' : '';

            return `
                <div class="fleet-mini-card ${isActive}" onclick="app.switchVehicle('${item.id}')">
                    <div>
                        <div style="font-weight:700; display:flex; align-items:center; gap:6px;">
                            <span class="dot ${dotClass}"></span> ${item.plate}
                        </div>
                        <div style="font-size:11px; margin-top:3px;" class="${textClass}">
                            ${item.model} • ${item.status}
                        </div>
                    </div>
                    <div style="text-align:right; font-family:var(--font-mono);">
                        <strong>${item.speed}</strong><br><small style="color:var(--text-secondary)">km/h</small>
                    </div>
                </div>
            `;
        }).join('');
    }

    async switchVehicle(vehicleId) {
        try {
            const res = await fetch(`api/endpoint.php?action=telemetry&id=${vehicleId}`);
            const data = await res.json();
            if (data.status === 'success') {
                this.currentVehicleId = vehicleId;
                this.updateDashboardUI(data);
                this.renderNearbyFleet(data.nearby_fleet);
                this.showToast(`Memuat telemetri unit ${data.vehicle.plate}`);
            }
        } catch (err) {
            console.error('Gagal mengambil data telemetri:', err);
        }
    }

    updateDashboardUI(data) {
        const v = data.vehicle;
        document.getElementById('vh-model').textContent = v.model;
        document.getElementById('vh-plate').textContent = v.plate;
        document.getElementById('vh-renter').textContent = v.renter.name;
        document.getElementById('vh-nik').textContent = v.renter.nik;
        document.getElementById('vh-period').textContent = v.renter.period;
        document.getElementById('vh-day').textContent = v.renter.day_info;
        document.getElementById('vh-movement').textContent = v.movement_status;
        document.getElementById('vh-speed-chip').textContent = `${v.telemetry.speed} km/h`;
        document.getElementById('vh-device').textContent = v.device;

        // KPI
        document.getElementById('kpi-speed').textContent = v.telemetry.speed;
        document.getElementById('kpi-battery').textContent = `${v.telemetry.battery_pct}%`;
        document.getElementById('kpi-voltage').textContent = `Voltase Aki: ${v.telemetry.voltage} (Normal)`;
        document.getElementById('kpi-sat').textContent = `${v.telemetry.satellites} Satelit (Akurasi: ${v.telemetry.accuracy})`;
        document.getElementById('coord-display').textContent = `${v.telemetry.lat.toFixed(6)}, ${v.telemetry.lng.toFixed(6)}`;
        document.getElementById('heading-display').textContent = v.telemetry.heading;

        // SPK R4 & Kalkulator
        document.getElementById('spk-zone-tag').textContent = v.geofence.zone_name;
        document.getElementById('spk-detected').textContent = v.geofence.first_detected;
        document.getElementById('spk-duration').textContent = v.penalty.duration_text;
        document.getElementById('spk-deviation').textContent = `${v.geofence.deviation_km} Km dari Garis Batas`;
        document.getElementById('calc-hours').textContent = v.penalty.billed_hours;
        document.getElementById('calc-total').textContent = v.penalty.total_fee_formatted;

        // Logs
        const logContainer = document.getElementById('system-logs');
        logContainer.innerHTML = v.logs.map(log => `
            <div class="log-item">
                <span class="text-green">✓ ${log.text}</span>
                <span class="log-time">${log.time}</span>
            </div>
        `).join('');
    }

    startTelemetryStream() {
        // Simulasi fluktuasi kecepatan & koordinat realtime setiap 3 detik
        setInterval(() => {
            const speedEl = document.getElementById('kpi-speed');
            const chipSpeedEl = document.getElementById('vh-speed-chip');
            const currentSpeed = parseInt(speedEl.textContent, 10);

            if (currentSpeed > 0) {
                const delta = Math.floor(Math.random() * 5) - 2; // -2 s/d +2 km/h
                const nextSpeed = Math.max(15, Math.min(68, currentSpeed + delta));
                speedEl.textContent = nextSpeed;
                chipSpeedEl.textContent = `${nextSpeed} km/h`;
            }
        }, 3000);
    }

    showToast(message) {
        const container = document.getElementById('toast-container');
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => toast.remove(), 3500);
    }
}

// Dispatcher Global Actions
async function triggerDispatchAction(command) {
    const res = await fetch(`api/endpoint.php?id=${app.currentVehicleId}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ command })
    });
    const result = await res.json();
    app.showToast(result.message);
}

function triggerEmergencyCutOff() {
    if (confirm('PERINGATAN ESKALASI DARURAT:\nAnda akan meneruskan unit ini ke Layar 4 Incident Center & mengaktifkan protokol Engine Cut-Off. Lanjutkan?')) {
        triggerDispatchAction('EMERGENCY_CUTOFF_ESCALATION');
    }
}

const app = new MotoGuardTelematics(window.INITIAL_PAYLOAD);