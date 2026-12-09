<?php
declare(strict_types=1);

// Mengatur header respons agar selalu mengembalikan format JSON UTF-8
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/TelematicsService.php';

try {
    $service = new TelematicsService();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $vehicleId = isset($_GET['id']) ? trim((string) $_GET['id']) : 'D4521ABC';

    // 1. Menangani Request POST (Tindakan Cepat & Eskalasi Dispatcher)
    if ($method === 'POST') {
        $rawInput = file_get_contents('php://input');
        $payload = json_decode($rawInput ?: '{}', true);

        if (!is_array($payload) || empty($payload['command'])) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Parameter command tidak valid atau kosong.'
            ]);
            exit;
        }

        $command = htmlspecialchars((string) $payload['command'], ENT_QUOTES, 'UTF-8');

        // Daftar perintah dispatcher yang diizinkan
        $allowedCommands = [
            'RIWAYAT_RUTE' => 'Memuat log jejak koordinat GPS historis',
            'ULANGI_NOTIF_WA' => 'Mengirim ulang peringatan otomatis R4 via WhatsApp',
            'WA_CALL_RENTER' => 'Menginisiasi panggilan suara terenkripsi ke penyewa',
            'EMERGENCY_CUTOFF_ESCALATION' => 'PROSES ESKALASI: Protokol Engine Cut-Off & Tim Lapangan diaktifkan'
        ];

        $actionDesc = $allowedCommands[$command] ?? "Menjalankan perintah khusus [{$command}]";

        echo json_encode([
            'status' => 'success',
            'vehicle_id' => $vehicleId,
            'command' => $command,
            'message' => "{$actionDesc} untuk unit {$vehicleId}.",
            'timestamp' => date('H:i:s') . ' WIB'
        ]);
        exit;
    }

    // 2. Menangani Request GET (Pengambilan Data Telemetri & Kalkulasi R4)
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'telemetry';

        if ($action === 'telemetry') {
            $telemetryData = $service->getVehicleTelemetry($vehicleId);
            echo json_encode($telemetryData);
            exit;
        }

        http_response_code(400);
        echo json_encode([
            'status' => 'error',
            'message' => 'Action API tidak dikenali.'
        ]);
        exit;
    }

    // 3. Menolak Metode HTTP selain GET dan POST
    http_response_code(405);
    echo json_encode([
        'status' => 'error',
        'message' => "Metode HTTP {$method} tidak diizinkan."
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Terjadi kesalahan internal pada server telematika.',
        'detail' => $e->getMessage()
    ]);
}