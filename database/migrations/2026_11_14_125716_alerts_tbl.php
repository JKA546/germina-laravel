<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create the `alerts` table.
 *
 * PURPOSE IN GERMINA ARCHITECTURE:
 * Stores all threshold violations, media readiness confirmations, and test notifications.
 *
 * HOW IT FITS THE WORKFLOW:
 * 1. When `SensorController` receives high humidity or temperature, it creates an alert
 *    record and forwards it to `TelegramService` if enabled.
 * 2. When `ChecklistController` records Step 3 EC < 0.5 mS/cm, it logs an 'info' alert
 *    confirming the cocopeat is washed and safe for sowing.
 * 3. Operators view and acknowledge alerts inside `alerts.html`.
 */
return new class extends Migration
{
    /**
     * Run the migrations to create the `alerts` table.
     */
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Nursery identifier so alerts stay scoped to the active greenhouse
            $table->string('nursery_id')->default('la_trinidad_01')->index();

            // Optional link to a specific batch (used for Step 3 'media_ready' alerts;
            // null for general greenhouse microclimate sensor alerts)
            $table->foreignId('batch_id')
                  ->nullable()
                  ->constrained('batches')
                  ->nullOnDelete();

            // Category key used for 30-minute deduplication and UI icon selection:
            // 'humidity_high', 'temperature_high', 'soil_moisture_low', 'ec_high', 'media_ready', 'test'
            $table->string('alert_type')->index();

            // Farmer-friendly message explaining what happened and what action to take
            $table->text('message');

            // Visual urgency level: 'info' (blue/green), 'warning' (amber), 'critical' (red)
            $table->string('severity')->default('warning');

            // Timestamp when the condition occurred (used for deduplication window checks)
            $table->timestamp('triggered_at')->index();

            // Tracks whether the nursery operator has seen and dismissed the alert
            $table->boolean('acknowledged')->default(false);

            // Timestamp when the farmer clicked "Acknowledge" in the PWA
            $table->timestamp('acknowledged_at')->nullable();

            // Flag confirming whether Telegram Bot API delivery succeeded
            $table->boolean('telegram_sent')->default(false);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};