<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\Batch;
use App\Models\ChecklistItem;
use App\Models\SensorReading;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Database Seeder: DatabaseSeeder
 *
 * WHY SEEDERS ARE ESSENTIAL FOR STUDENT DEMOS:
 * During thesis defense or stakeholder presentations, the team may not have a
 * live ESP32-C3 sensor plugged into a greenhouse. Running `php artisan migrate --seed`
 * immediately populates SQLite with realistic Benguet microclimate history, an
 * active Green Ice lettuce batch, a 9-step cocopeat checklist, and sample alerts
 * so the PWA dashboard and 7-day Chart.js graph work out of the box.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's SQLite database with realistic La Trinidad nursery data.
     */
    public function run(): void
    {
        // 1. Create default nursery settings (Telegram disabled until user enters their token)
        Setting::updateOrCreate(
            ['nursery_id' => 'la_trinidad_01'],
            [
                'telegram_bot_token'          => null,
                'telegram_chat_id'            => null,
                'telegram_enabled'            => false,
                'humidity_threshold_max'      => 85.00,
                'temperature_threshold_max'   => 27.00,
                'soil_moisture_threshold_min' => 35.00,
                'ec_threshold_max'            => 1.50,
            ]
        );

        // 2. Create one active sample batch: Batch #12 (Green Ice, 10 trays, sown 8 days ago)
        $sowingDate = now()->subDays(8)->startOfDay();
        $batch = Batch::create([
            'name'                     => 'Batch #12',
            'variety'                  => 'Green Ice',
            'tray_count'               => 10,
            'sowing_date'              => $sowingDate->toDateString(),
            'expected_transplant_date' => $sowingDate->copy()->addDays(18)->toDateString(),
            'status'                   => 'active',
        ]);

        // 3. Generate the 9 media preparation checklist items (initially uncompleted)
        foreach (Batch::MEDIA_PREP_STEPS as $step) {
            ChecklistItem::create([
                'batch_id'    => $batch->id,
                'step_number' => $step['step_number'],
                'step_name'   => $step['step_name'],
                'category'    => $step['category'],
                'completed'   => false,
                'notes'       => null,
                'ec_reading'  => null,
            ]);
        }

        // 4. Generate 28 realistic Benguet greenhouse sensor readings across the past 7 days
        // (4 readings per day: morning, noon, afternoon fog spike, evening)
        $totalPoints = 28;
        for ($i = $totalPoints - 1; $i >= 0; $i--) {
            $timestamp = now()->subHours($i * 6);
            $hour = (int) $timestamp->format('H');

            // Simulate Benguet highland diurnal cycle:
            // Cool mornings/nights (18–20°C), warmer midday (23–25.8°C)
            $temp = ($hour >= 10 && $hour <= 15)
                ? round(mt_rand(230, 258) / 10, 1)
                : round(mt_rand(182, 215) / 10, 1);

            // Afternoon mountain fog in La Trinidad frequently spikes humidity above 85%
            $isAfternoonSpike = ($hour >= 14 && $hour <= 18 && $i % 3 === 0);
            $humidity = $isAfternoonSpike
                ? round(mt_rand(870, 945) / 10, 2)
                : round(mt_rand(660, 825) / 10, 2);

            $soilMoisture = round(mt_rand(520, 780) / 10, 2);
            $ec = round(mt_rand(32, 74) / 100, 2);

            SensorReading::create([
                'nursery_id'        => 'la_trinidad_01',
                'node_id'           => 'GER-001',
                'temperature_c'     => $temp,
                'humidity_pct'      => $humidity,
                'soil_moisture_pct' => $soilMoisture,
                'ec_ms_cm'          => $ec,
                'recorded_at'       => $timestamp,
            ]);
        }

        // 5. Create 4 sample alerts (mix of acknowledged and unacknowledged)
        Alert::create([
            'nursery_id'      => 'la_trinidad_01',
            'batch_id'        => null,
            'alert_type'      => 'humidity_high',
            'message'         => 'High Humidity (91.4% > 85.0%): Open greenhouse side vents to prevent fungal damping-off.',
            'severity'        => 'warning',
            'triggered_at'    => now()->subHours(2),
            'acknowledged'    => false,
            'acknowledged_at' => null,
            'telegram_sent'   => false,
        ]);

        Alert::create([
            'nursery_id'      => 'la_trinidad_01',
            'batch_id'        => $batch->id,
            'alert_type'      => 'media_ready',
            'message'         => 'Media Ready for Sowing: Batch #12 (Green Ice) cocopeat runoff EC verified at 0.42 mS/cm (< 0.5 mS/cm target).',
            'severity'        => 'info',
            'triggered_at'    => now()->subDays(1),
            'acknowledged'    => true,
            'acknowledged_at' => now()->subDays(1)->addMinutes(15),
            'telegram_sent'   => false,
        ]);

        Alert::create([
            'nursery_id'      => 'la_trinidad_01',
            'batch_id'        => null,
            'alert_type'      => 'humidity_high',
            'message'         => 'Critical Humidity (94.2% > 85.0%): Roll up side plastic curtains immediately during afternoon fog.',
            'severity'        => 'critical',
            'triggered_at'    => now()->subDays(2),
            'acknowledged'    => true,
            'acknowledged_at' => now()->subDays(2)->addMinutes(20),
            'telegram_sent'   => false,
        ]);

        Alert::create([
            'nursery_id'      => 'la_trinidad_01',
            'batch_id'        => null,
            'alert_type'      => 'soil_moisture_low',
            'message'         => 'Low Tray Moisture (32.5% < 35.0%): Mist 200-cell trays lightly so cocopeat plugs stay moist.',
            'severity'        => 'warning',
            'triggered_at'    => now()->subDays(3),
            'acknowledged'    => false,
            'acknowledged_at' => null,
            'telegram_sent'   => false,
        ]);
    }
}