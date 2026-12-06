<?php
/**
 * Germina ESP32-C3 Hardware Demo Simulator (mock-sensor.php)
 *
 * Pure-PHP replacement for mock-sensor.js so the team can simulate
 * ESP32-C3 telemetry on Windows without installing Node.js or npm.
 *
 * Run with: php mock-sensor.php
 */

$endpoint = 'http://127.0.0.1:8000/api/sensor-data';
$intervalSeconds = 300; // 5 minutes (change to 10 for fast live demos)

echo "🌱 Starting Germina ESP32-C3 PHP Demo Simulator...\n";
echo "📡 Target API: {$endpoint}\n\n";

while (true) {
    // 20% chance of afternoon humidity spike (87–92%) to trigger alerts
    $spikeHumidity = (mt_rand(1, 100) <= 20);

    $payload = json_encode([
        'nursery_id'        => 'la_trinidad_01',
        'node_id'           => 'GER-001',
        'temperature_c'     => round(mt_rand(180, 260) / 10, 1),
        'humidity_pct'      => $spikeHumidity
            ? round(mt_rand(870, 920) / 10, 1)
            : round(mt_rand(650, 845) / 10, 1),
        'soil_moisture_pct' => round(mt_rand(500, 800) / 10, 1),
        'ec_ms_cm'          => round(mt_rand(30, 80) / 100, 2),
    ]);

    $context = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content'       => $payload,
            'timeout'       => 10,
            'ignore_errors' => true,
        ],
    ]);

    $rawResponse = @file_get_contents($endpoint, false, $context);
    $time = date('h:i:s A');

    if ($rawResponse === false) {
        echo "[{$time}] ❌ Could not reach Laravel. Is 'php artisan serve' running?\n";
    } else {
        $json = json_decode($rawResponse, true);
        $data = json_decode($payload, true);
        $status = !empty($json['alert_triggered'])
            ? "⚠️ ALERT: {$json['alert_message']}"
            : '✅ Normal';

        echo "[{$time}] Sent -> Temp: {$data['temperature_c']}°C | Humidity: {$data['humidity_pct']}% | Moisture: {$data['soil_moisture_pct']}% | EC: {$data['ec_ms_cm']} mS/cm | {$status}\n";
    }

    sleep($intervalSeconds);
}