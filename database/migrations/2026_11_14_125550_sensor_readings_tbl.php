<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create the `sensor_readings` table.
 *
 * PURPOSE IN GERMINA ARCHITECTURE:
 * This table acts as the time-series log for all environmental telemetry sent
 * by the ESP32-C3 greenhouse demo node (or `mock-sensor.js` during student demos).
 *
 * WHY THIS MATTERS FOR BENGUET NURSERIES:
 * In La Trinidad and Tublay, sudden afternoon fog pushes greenhouse relative
 * humidity to 85–98%, creating ideal conditions for damping-off fungal rot in
 * romaine lettuce seedlings. Storing continuous readings powers both real-time
 * threshold alerts and the 7-day Chart.js trend graph on the dashboard.
 */
return new class extends Migration
{
    /**
     * Run the migrations to create the `sensor_readings` table in SQLite.
     */
    public function up(): void
    {
        Schema::create('sensor_readings', function (Blueprint $table) {
            // Primary auto-incrementing ID for each telemetry packet
            $table->bigIncrements('id');

            // Identifies which greenhouse nursery sent the reading.
            // Hardcoded to 'la_trinidad_01' for the single-nursery MVP,
            // while keeping the schema ready for multi-farm scaling later.
            $table->string('nursery_id')->default('la_trinidad_01')->index();

            // Hardware identifier for the ESP32-C3 sensor node inside the greenhouse
            $table->string('node_id')->default('GER-001');

            // Air temperature in degrees Celsius (e.g., 22.4°C).
            // Romaine lettuce germinates best between 18°C and 24°C.
            $table->decimal('temperature_c', 4, 1);

            // Relative air humidity percentage (0.00 to 100.00%).
            // Above 85% triggers ventilation warnings to prevent fungal growth.
            $table->decimal('humidity_pct', 5, 2);

            // Volumetric moisture content in seedling trays (0.00 to 100.00%).
            // Below 35% risks drying out shallow 200-cell tray plugs.
            $table->decimal('soil_moisture_pct', 5, 2);

            // Electrical Conductivity (mS/cm) of cocopeat wash runoff water.
            // Raw cocopeat contains high sodium/potassium salts (often > 2.0 mS/cm)
            // that burn young lettuce roots if not washed below 0.5 mS/cm.
            $table->decimal('ec_ms_cm', 4, 2);

            // Exact timestamp when the sensor captured the measurement
            $table->timestamp('recorded_at')->index();

            // Standard Laravel created_at and updated_at audit columns
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations by dropping the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('sensor_readings');
    }
};