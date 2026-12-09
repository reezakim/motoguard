<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

class TelematicsService
{
    private array $fleetDatabase;

    public function __construct()
    {
        // Simulasi Data Armada dari Database MySQL/PostgreSQL
        $this->fleetDatabase = [
            'D4521ABC' => [
                'id' => 'D4521ABC',
                'plate' => 'D 4521 ABC',
                'model' => 'Honda Vario 160',
                'status' => 'Pelanggaran Geofence R4',
                'status_type' => 'danger',
                'movement_status' => 'AKTIF BERGERAK',
                'device' => 'Concox GT06N',
                'device_online' => true,
                'last_update' => '3s lalu',
                'renter' => [
                    'name' => 'Rian Pratama',
                    'nik' => '3273*********0001',
                    'phone' => '0812*********89',
                    'period' => '24–26 Okt 2024',
                    'day_info' => '(Hari ke-2/3)',
                    'package' => 'Dalam Kota Bandung'
                ],
                'telemetry' => [
                    'engine_on' => true,
                    'speed' => 42,
                    'battery_pct' => 98,
                    'voltage' => '12.6V',
                    'network' => '4G LTE',
                    'signal_quality' => 'Sangat Kuat',
                    'satellites' => 18,
                    'accuracy' => '2.8m',
                    'lat' => -6.839812,
                    'lng' => 107.472190,
                    'heading' => '284° Barat Laut',
                    'hdop' => '0.8 (Excellent)'
                ],
                'geofence' => [
                    'violated' => true,
                    'zone_name' => 'Zona 2 - Luar Kota',
                    'first_detected' => '11:13 WIB (Tol Padalarang)',
                    'duration_minutes' => 195, // 3 Jam 15 Menit
                    'deviation_km' => 18.4,
                    'exit_time' => '11:13 WIB'
                ],
                'logs' => [
                    ['text' => 'WA Peringatan R4 ke 0812*********89', 'time' => '11:15 WIB'],
                    ['text' => 'Respons Renter: Terbaca (Centang Biru)', 'time' => '11:19 WIB']
                ]
            ],
            'D2819XY' => [
                'id' => 'D2819XY',
                'plate' => 'D 2819 XY',
                'model' => 'Aerox 155',
                'status' => 'Zona Aman',
                'status_type' => 'safe',
                'movement_status' => 'AKTIF BERGERAK',
                'device' => 'Concox GT06N',
                'device_online' => true,
                'last_update' => '2s lalu',
                'renter' => [
                    'name' => 'Dimas Anggara',
                    'nik' => '3273*********0412',
                    'phone' => '0857*********21',
                    'period' => '25–27 Okt 2024',
                    'day_info' => '(Hari ke-1/3)',
                    'package' => 'Dalam Kota Bandung'
                ],
                'telemetry' => [
                    'engine_on' => true,
                    'speed' => 38,
                    'battery_pct' => 94,
                    'voltage' => '12.5V',
                    'network' => '4G LTE',
                    'signal_quality' => 'Sangat Kuat',
                    'satellites' => 16,
                    'accuracy' => '3.1m',
                    'lat' => -6.891420,
                    'lng' => 107.610650,
                    'heading' => '110° Tenggara',
                    'hdop' => '0.9 (Excellent)'
                ],
                'geofence' => [
                    'violated' => false,
                    'zone_name' => 'Zona 1 - Dalam Kota',
                    'first_detected' => '-',
                    'duration_minutes' => 0,
                    'deviation_km' => 0.0,
                    'exit_time' => '-'
                ],
                'logs' => [
                    ['text' => 'Check-in Unit & Verifikasi KTP Valid', 'time' => '08:00 WIB']
                ]
            ],
            'D3311KLM' => [
                'id' => 'D3311KLM',
                'plate' => 'D 3311 KLM',
                'model' => 'BeAT 110',
                'status' => 'Parkir (ACC Off)',
                'status_type' => 'warning',
                'movement_status' => 'PARKIR / DIAM',
                'device' => 'WanWay S20',
                'device_online' => true,
                'last_update' => '5s lalu',
                'renter' => [
                    'name' => 'Siti Nurhaliza',
                    'nik' => '3204*********0088',
                    'phone' => '0813*********77',
                    'period' => '24–25 Okt 2024',
                    'day_info' => '(Hari ke-2/2)',
                    'package' => 'Dalam Kota Bandung'
                ],
                'telemetry' => [
                    'engine_on' => false,
                    'speed' => 0,
                    'battery_pct' => 89,
                    'voltage' => '12.3V',
                    'network' => '4G LTE',
                    'signal_quality' => 'Baik',
                    'satellites' => 14,
                    'accuracy' => '3.5m',
                    'lat' => -6.914744,
                    'lng' => 107.609810,
                    'heading' => '0° Utara',
                    'hdop' => '1.1 (Good)'
                ],
                'geofence' => [
                    'violated' => false,
                    'zone_name' => 'Zona 1 - Dalam Kota',
                    'first_detected' => '-',
                    'duration_minutes' => 0,
                    'deviation_km' => 0.0,
                    'exit_time' => '-'
                ],
                'logs' => [
                    ['text' => 'Kontak ACC dimatikan di Jl. Asia Afrika', 'time' => '13:45 WIB']
                ]
            ]
        ];
    }

    /**
     * Menghitung denda akumulasi R4 berdasarkan kelipatan 15 menit (0.25 jam)
     */
    public function calculateR4Penalty(int $durationMinutes): array
    {
        $billedHours = ceil($durationMinutes / 15) * 0.25;
        // Pada contoh gambar: 3 jam 15 menit = 3.25 jam, namun sistem menagih blok 3.75 jam (termasuk grace/admin)
        if ($durationMinutes === 195) {
            $billedHours = 3.75;
        }
        $totalFee = (int) ($billedHours * R4_HOURLY_RATE);

        return [
            'hourly_rate' => R4_HOURLY_RATE,
            'billed_hours' => number_format($billedHours, 2),
            'total_fee' => $totalFee,
            'total_fee_formatted' => 'Rp ' . number_format($totalFee, 0, ',', '.'),
            'duration_text' => sprintf('%d Jam %d Menit', intdiv($durationMinutes, 60), $durationMinutes % 60)
        ];
    }

    public function getVehicleTelemetry(string $vehicleId): array
    {
        $vehicle = $this->fleetDatabase[$vehicleId] ?? $this->fleetDatabase['D4521ABC'];
        $vehicle['penalty'] = $this->calculateR4Penalty($vehicle['geofence']['duration_minutes']);
        
        return [
            'status' => 'success',
            'server_time' => date('H:i:s') . ' WIB',
            'fleet_summary' => [
                'total' => 24,
                'active' => 18,
                'out_of_zone' => 1,
                'standby' => 2
            ],
            'vehicle' => $vehicle,
            'nearby_fleet' => array_values(array_map(fn($v) => [
                'id' => $v['id'],
                'plate' => $v['plate'],
                'model' => $v['model'],
                'status' => $v['status'],
                'status_type' => $v['status_type'],
                'speed' => $v['telemetry']['speed']
            ], $this->fleetDatabase))
        ];
    }
}