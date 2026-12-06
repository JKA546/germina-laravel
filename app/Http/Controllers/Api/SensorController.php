<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\SensorReading;
use App\Models\Setting;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API Controller: SensorController
 *
 * Handles incoming telemetry from the ESP32-C3 greenhouse node (or mock-sensor.js)
 * and serves latest/historical microclimate data to the PWA dashboard.
 */
class SensorController extends Controller
{
    /**
     * Inject TelegramService via Laravel's service container.
     */
    public function __construct(
        protected TelegramService $telegramService
    ) {}

    /**
     * Store a new sensor reading from the ESP32-C3 node and evaluate alert thresholds.
     *
     * Endpoint: POST /api/sensor-data
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        // Validate incoming sensor payload
        $validated = $request->validate([
            'nursery_id'        => 'nullable|string|max:64',
            'node_id'           => 'nullable|string|max:64',
            'temperature_c'     => 'required|numeric|min:-10|max:60',
            'humidity_pct'      => 'required|numeric|min:0|max:100',
            'soil_moisture_pct' => 'required|numeric|min:0|max:100',
            'ec_ms_cm'          => 'required|numeric|min:0|max:20',
            'recorded_at'       => 'nullable|date',
        ]);

        $nurseryId = $validated['nursery_id'] ?? 'la_trinidad_01';

        // Persist the telemetry reading into SQLite
        $reading = SensorReading::create([
            'nursery_id'        => $nurseryId,
            'node_id'           => $validated['node_id'] ?? 'GER-001',
            'temperature_c'     => $validated['temperature_c'],
            'humidity_pct'      => $validated['humidity_pct'],
            'soil_moisture_pct' => $validated['soil_moisture_pct'],
            'ec_ms_cm'          => $validated['ec_ms_cm'],
            'recorded_at'       => $validated['recorded_at'] ?? now(),
        ]);

        // Evaluate all four metrics against user-configured thresholds
        $triggeredAlerts = $this->evaluateThresholds($reading);

        return response()->json([
            'success'         => true,
            'data'            => [
                'reading' => $reading,
                'alerts'  => $triggeredAlerts,
            ],
            'alert_triggered' => count($triggeredAlerts) > 0,
            'alert_message'   => $triggeredAlerts[0]->message ?? null,
            'message'         => 'Sensor reading recorded successfully.',
        ], 201);
    }

    /**
     * Evaluate sensor readings against user-defined thresholds.
     *
     * WHY WE CHECK SETTINGS EVERY TIME:
     * Farmers can adjust humidity, temperature, and soil moisture thresholds at any
     * time on the Alerts & Settings screen. Reading directly from the `settings` table
     * ensures new limits take effect on the very next sensor packet.
     *
     * WHY DEDUPLICATION MATTERS:
     * When greenhouse humidity hovers at 86% for an hour, an ESP32 sending data every
     * 5 minutes would otherwise fire 12 identical Telegram messages. Checking for an
     * existing alert of the same `alert_type` within the last 30 minutes prevents
     * notification fatigue while still re-alerting if the issue persists past 30 mins.
     *
     * WARNING VS. CRITICAL SEVERITY:
     * - 'warning': Value just crossed the farmer's safe threshold (early intervention).
     * - 'critical': Value is dangerously far past the threshold (immediate crop loss risk).
     *
     * @param  SensorReading  $reading
     * @return array<int, Alert>
     */
    protected function evaluateThresholds(SensorReading $reading): array
    {
        // Fetch or initialize default settings for this nursery
        $setting = Setting::firstOrCreate(
            ['nursery_id' => $reading->nursery_id],
            [
                'humidity_threshold_max'      => 85.00,
                'temperature_threshold_max'   => 27.00,
                'soil_moisture_threshold_min' => 35.00,
                'ec_threshold_max'            => 1.50,
            ]
        );

        $violations = [];

        // 1. Check High Relative Humidity (> max threshold, e.g., > 85%)
        if ($reading->humidity_pct > $setting->humidity_threshold_max) {
            $severity = $reading->humidity_pct >= ($setting->humidity_threshold_max + 7) ? 'critical' : 'warning';
            $violations[] = [
                'type'      => 'humidity_high',
                'severity'  => $severity,
                'value'     => "{$reading->humidity_pct}%",
                'threshold' => "{$setting->humidity_threshold_max}%",
                'message'   => "High Humidity ({$reading->humidity_pct}% > {$setting->humidity_threshold_max}%): Open greenhouse side vents to prevent fungal damping-off.",
            ];
        }

        // 2. Check High Air Temperature (> max threshold, e.g., > 27°C)
        if ($reading->temperature_c > $setting->temperature_threshold_max) {
            $severity = $reading->temperature_c >= ($setting->temperature_threshold_max + 4) ? 'critical' : 'warning';
            $violations[] = [
                'type'      => 'temperature_high',
                'severity'  => $severity,
                'value'     => "{$reading->temperature_c}°C",
                'threshold' => "{$setting->temperature_threshold_max}°C",
                'message'   => "High Temperature ({$reading->temperature_c}°C > {$setting->temperature_threshold_max}°C): Increase airflow or roll down shade net to prevent lettuce bolting/wilting.",
            ];
        }

        // 3. Check Low Tray Soil Moisture (< min threshold, e.g., < 35%)
        if ($reading->soil_moisture_pct < $setting->soil_moisture_threshold_min) {
            $severity = $reading->soil_moisture_pct <= ($setting->soil_moisture_threshold_min - 10) ? 'critical' : 'warning';
            $violations[] = [
                'type'      => 'soil_moisture_low',
                'severity'  => $severity,
                'value'     => "{$reading->soil_moisture_pct}%",
                'threshold' => "{$setting->soil_moisture_threshold_min}%",
                'message'   => "Low Tray Moisture ({$reading->soil_moisture_pct}% < {$setting->soil_moisture_threshold_min}%): Mist seedling trays lightly so cocopeat plugs stay moist.",
            ];
        }

        // 4. Check High Electrical Conductivity / Salt Level (> max threshold, e.g., > 1.50 mS/cm)
        if ($reading->ec_ms_cm > $setting->ec_threshold_max) {
            $severity = $reading->ec_ms_cm >= ($setting->ec_threshold_max + 0.5) ? 'critical' : 'warning';
            $violations[] = [
                'type'      => 'ec_high',
                'severity'  => $severity,
                'value'     => "{$reading->ec_ms_cm} mS/cm",
                'threshold' => "{$setting->ec_threshold_max} mS/cm",
                'message'   => "High Salt Level / EC ({$reading->ec_ms_cm} mS/cm > {$setting->ec_threshold_max} mS/cm): Flush cocopeat media with clean water to prevent root salt burn.",
            ];
        }

        $createdAlerts = [];

        foreach ($violations as $violation) {
            // 30-minute deduplication guard: skip if same alert type already fired recently
            $duplicateExists = Alert::where('nursery_id', $reading->nursery_id)
                ->where('alert_type', $violation['type'])
                ->where('triggered_at', '>=', now()->subMinutes(30))
                ->exists();

            if ($duplicateExists) {
                continue;
            }

            // Create the alert record in SQLite
            $alert = Alert::create([
                'nursery_id'    => $reading->nursery_id,
                'alert_type'    => $violation['type'],
                'message'       => $violation['message'],
                'severity'      => $violation['severity'],
                'triggered_at'  => now(),
                'acknowledged'  => false,
                'telegram_sent' => false,
            ]);

            // Dispatch Telegram notification if enabled in nursery settings
            if ($setting->shouldSendTelegram()) {
                $formatted = $this->telegramService->formatMessage(
                    $alert,
                    $violation['value'],
                    $violation['threshold']
                );
                $sent = $this->telegramService->sendAlert($formatted, $violation['type']);

                if ($sent) {
                    $alert->update(['telegram_sent' => true]);
                }
            }

            $createdAlerts[] = $alert;
        }

        return $createdAlerts;
    }

    /**
     * Return the most recent sensor reading and active thresholds for the dashboard.
     *
     * Endpoint: GET /api/sensor-data/latest
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function latest(Request $request): JsonResponse
    {
        $nurseryId = $request->query('nursery_id', 'la_trinidad_01');

        $latest = SensorReading::where('nursery_id', $nurseryId)
            ->orderBy('recorded_at', 'desc')
            ->first();

        $settings = Setting::where('nursery_id', $nurseryId)->first();

        return response()->json([
            'success' => true,
            'data'    => [
                'reading'    => $latest,
                'thresholds' => $settings ? [
                    'humidity_threshold_max'      => $settings->humidity_threshold_max,
                    'temperature_threshold_max'   => $settings->temperature_threshold_max,
                    'soil_moisture_threshold_min' => $settings->soil_moisture_threshold_min,
                    'ec_threshold_max'            => $settings->ec_threshold_max,
                ] : null,
            ],
            'message' => $latest ? 'Latest reading fetched.' : 'No sensor readings recorded yet.',
        ]);
    }

    /**
     * Return historical sensor readings formatted for Chart.js 7-day trend visualization.
     *
     * Endpoint: GET /api/sensor-data/history?days=7
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function history(Request $request): JsonResponse
    {
        $nurseryId = $request->query('nursery_id', 'la_trinidad_01');
        $days      = max(1, min(30, (int) $request->query('days', 7)));

        $readings = SensorReading::where('nursery_id', $nurseryId)
            ->where('recorded_at', '>=', now()->subDays($days))
            ->orderBy('recorded_at', 'asc')
            ->get();

        // Format arrays directly for Chart.js labels and datasets
        $labels      = $readings->map(fn ($r) => $r->recorded_at->format('M d H:i'))->values();
        $humidity    = $readings->pluck('humidity_pct')->values();
        $temperature = $readings->pluck('temperature_c')->values();

        return response()->json([
            'success' => true,
            'data'    => [
                'days'        => $days,
                'labels'      => $labels,
                'humidity'    => $humidity,
                'temperature' => $temperature,
                'readings'    => $readings,
            ],
            'message' => "Fetched {$readings->count()} historical readings.",
        ]);
    }
}